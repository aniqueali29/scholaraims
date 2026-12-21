(function () {
  'use strict';

  const setup = document.getElementById('setupRequired');
  const startupState = document.getElementById('startupState');
  const scanner = document.getElementById('scanner');
  const scanForm = document.getElementById('scanForm');
  const input = document.getElementById('cardInput');
  const result = document.getElementById('result');
  const scanResultModal = document.getElementById('scanResultModal');
  const scanResultClose = document.getElementById('scanResultClose');
  const scanResultVisual = document.getElementById('scanResultVisual');
  const scanResultIcon = document.getElementById('scanResultIcon');
  const scanResultState = document.getElementById('scanResultState');
  const scanResultName = document.getElementById('scanResultName');
  const scanResultMeta = document.getElementById('scanResultMeta');
  const scanResultMessage = document.getElementById('scanResultMessage');
  const status = document.getElementById('networkStatus');
  const deviceMeta = document.getElementById('deviceMeta');
  const deviceState = document.getElementById('deviceState');
  const institutionName = document.getElementById('institutionName');
  const institutionLogo = document.getElementById('institutionLogo');
  const institutionFavicon = document.getElementById('institutionFavicon');
  const terminalClock = document.getElementById('terminalClock');
  const terminalDate = document.getElementById('terminalDate');
  const queueSummary = document.getElementById('queueSummary');
  const lastSync = document.getElementById('lastSync');
  const lastSyncTime = document.getElementById('lastSyncTime');
  const totalStudentCount = document.getElementById('totalStudentCount');
  const studentCountScope = document.getElementById('studentCountScope');
  const markedCount = document.getElementById('markedCount');
  const pendingCount = document.getElementById('pendingCount');
  const reviewCount = document.getElementById('reviewCount');
  const timeScheme = document.getElementById('timeScheme');
  const onTimeRange = document.getElementById('onTimeRange');
  const lateRange = document.getElementById('lateRange');
  const checkoutRange = document.getElementById('checkoutRange');
  const timeSchemeStatus = document.getElementById('timeSchemeStatus');
  const rosterStatus = document.getElementById('rosterStatus');
  const retrySync = document.getElementById('retrySync');
  const viewQueue = document.getElementById('viewQueue');
  const viewStudentsCard = document.getElementById('viewStudentsCard');
  const viewPendingCard = document.getElementById('viewPendingCard');
  const viewReviewCard = document.getElementById('viewReviewCard');
  const viewMarkedCard = document.getElementById('viewMarkedCard');
  const queueModal = document.getElementById('queueModal');
  const queueModalClose = document.getElementById('queueModalClose');
  const queueModalEyebrow = document.getElementById('queueModalEyebrow');
  const queueModalTitle = document.getElementById('queueModalTitle');
  const queueModalDescription = document.getElementById('queueModalDescription');
  const queueColumnTime = document.getElementById('queueColumnTime');
  const queueColumnAction = document.getElementById('queueColumnAction');
  const queueColumnStatus = document.getElementById('queueColumnStatus');
  const queueRows = document.getElementById('queueRows');
  const submitScan = scanForm.querySelector('button[type="submit"]');
  let wakeLock = null;
  let terminalTimeZone = 'Asia/Karachi';
  let startupClockWarning = false;
  let stripLeadingZeros = false;
  let soundTone = 'crystal_beep';
  let scanResultDurationMs = 3000;
  let terminalOnline = navigator.onLine;
  let audioContext = null;
  let runtimeConfig = null;
  let selectedClass = '';
  let scanResultTimer = 0;
  let activeForegroundEventId = '';

  function formatTerminalTime(date, includeDate = false) {
    return new Intl.DateTimeFormat('en-PK', {
      timeZone: terminalTimeZone,
      ...(includeDate ? { weekday: 'short', day: '2-digit', month: 'short' } : {}),
      hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true
    }).format(date);
  }

  function updateClock() {
    const now = new Date();
    terminalClock.dateTime = now.toISOString();
    terminalDate.textContent = new Intl.DateTimeFormat('en-PK', {
      timeZone: terminalTimeZone, weekday: 'short', day: '2-digit', month: 'short', year: 'numeric'
    }).format(now);
    terminalClock.textContent = `${formatTerminalTime(now)} (${terminalTimeZone})`;
  }

  function formatSchemeTime(value) {
    const match = /^(\d{2}):(\d{2})/.exec(String(value || ''));
    if (!match) return '--';
    const hour = Number(match[1]);
    return `${hour % 12 || 12}:${match[2]} ${hour < 12 ? 'AM' : 'PM'}`;
  }

  function renderTimeScheme(policy) {
    if (!policy) {
      timeScheme.hidden = true;
      return;
    }
    timeScheme.hidden = false;
    const inactiveMessage = !policy.enabled
      ? 'Attendance scanning is disabled.'
      : (!policy.working_day ? 'No attendance is scheduled today.' : '');
    timeScheme.classList.toggle('inactive', Boolean(inactiveMessage));
    timeSchemeStatus.hidden = !inactiveMessage;
    timeSchemeStatus.textContent = inactiveMessage;
    onTimeRange.textContent = `${formatSchemeTime(policy.checkin_start)} – ${formatSchemeTime(policy.late_starts_at || policy.checkin_end)}`;
    lateRange.textContent = `${formatSchemeTime(policy.late_starts_at || policy.checkin_end)} – ${formatSchemeTime(policy.checkin_end)}`;
    checkoutRange.textContent = `${formatSchemeTime(policy.checkout_start)} – ${formatSchemeTime(policy.checkout_end)}`;
  }

  function setDeviceHealth(state, label) {
    deviceMeta.className = `device-meta ${state || ''}`.trim();
    deviceState.textContent = label;
  }

  function unlockAudio() {
    if (soundTone === 'muted' || soundTone === 'voice_alert') return;
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) return;
    audioContext ||= new AudioContext();
    if (audioContext.state === 'suspended') audioContext.resume().catch(() => {});
  }

  function playFeedback(type, studentName = '') {
    if (soundTone === 'muted') return;
    if (soundTone === 'voice_alert' && 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window) {
      const message = type === 'success'
        ? `${studentName || 'Student'}, attendance saved`
        : (type === 'warning' ? 'Scan warning' : 'Scan rejected');
      window.speechSynthesis.cancel();
      window.speechSynthesis.speak(new SpeechSynthesisUtterance(message));
      return;
    }
    unlockAudio();
    if (!audioContext) return;
    const frequencies = type === 'success'
      ? (soundTone === 'pleasant_chime' ? [523, 659, 784] : [880])
      : (type === 'warning' ? [440, 330] : [220, 180]);
    frequencies.forEach((frequency, index) => {
      const oscillator = audioContext.createOscillator();
      const gain = audioContext.createGain();
      const startsAt = audioContext.currentTime + index * 0.11;
      oscillator.frequency.value = frequency;
      gain.gain.setValueAtTime(0.0001, startsAt);
      gain.gain.exponentialRampToValueAtTime(0.12, startsAt + 0.015);
      gain.gain.exponentialRampToValueAtTime(0.0001, startsAt + 0.1);
      oscillator.connect(gain).connect(audioContext.destination);
      oscillator.start(startsAt);
      oscillator.stop(startsAt + 0.11);
    });
  }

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
    if (!['INPUT', 'BUTTON', 'TEXTAREA', 'SELECT'].includes(tag)) input.focus({ preventScroll: true });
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

  function clearRegistryConfig() {
    return new Promise((resolve, reject) => {
      const open = indexedDB.open('scholaraims-attendance-registry', 1);
      open.onupgradeneeded = () => {
        if (!open.result.objectStoreNames.contains('config')) open.result.createObjectStore('config', { keyPath: 'key' });
      };
      open.onerror = () => reject(open.error);
      open.onsuccess = () => {
        const tx = open.result.transaction('config', 'readwrite');
        tx.objectStore('config').delete('current');
        tx.oncomplete = resolve;
        tx.onerror = () => reject(tx.error);
      };
    });
  }

  async function bootstrapDevice(deviceToken, timeoutMs = 12000) {
    const apiUrl = new URL('../attendance_kiosk_api.php', window.location.href).href;
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeoutMs);
    let response;
    try {
      response = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${deviceToken}`, 'X-Kiosk-Token': deviceToken, 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'bootstrap' }),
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
    if (!response.ok || !data.success) throw new Error(data.message || 'This setup key is invalid or has been revoked.');
    return {
      institutionId: Number(data.institution_id),
      sessionId: Number(data.session_id),
      deviceId: Number(data.device_id),
      deviceName: data.device_name,
      institutionName: data.institution_name || 'ScholarAIMS',
      institutionLogoUrl: data.institution_logo_url || '',
      institutionFaviconUrl: data.institution_favicon_url || '',
      deviceToken: data.device_token || deviceToken,
      apiUrl: data.api_url || apiUrl,
      appUrl: data.app_url || window.location.href,
      timeZone: data.time_zone || 'Asia/Karachi',
      serverTime: data.server_time || '',
      scanDebounceSeconds: Number(data.scanner_settings?.scan_debounce_seconds || 3),
      scanResultPopupSeconds: Number(data.scanner_settings?.scan_result_popup_seconds || 3),
      stripLeadingZeros: Boolean(data.scanner_settings?.usb_strip_leading_zeros),
      soundTone: data.scanner_settings?.sound_tone || 'crystal_beep',
      attendanceClass: data.scanner_settings?.attendance_class || '',
      attendanceClasses: data.scanner_settings?.attendance_classes || []
    };
  }

  function applyRuntimeConfig(config, freshServerTime = '') {
    institutionName.textContent = config.institutionName || 'ScholarAIMS';
    institutionLogo.alt = config.institutionName ? `${config.institutionName} logo` : '';
    institutionLogo.src = config.institutionLogoUrl || '../assets/img/scholaraims_favicon.png';
    institutionFavicon.href = config.institutionFaviconUrl || '../assets/img/scholaraims_favicon.png';
    institutionLogo.onerror = () => {
      institutionLogo.onerror = null;
      institutionLogo.src = '../assets/img/scholaraims_favicon.png';
    };
    terminalTimeZone = config.timeZone || 'Asia/Karachi';
    scanResultDurationMs = Math.max(1000, Math.min(30000, Number(config.scanResultPopupSeconds || 3) * 1000));
    scanResultModal.style.setProperty('--scan-result-duration', `${scanResultDurationMs}ms`);
    stripLeadingZeros = Boolean(config.stripLeadingZeros);
    soundTone = config.soundTone || 'crystal_beep';
    selectedClass = config.attendanceClass || '';
    studentCountScope.textContent = selectedClass || 'All classes';
    const serverTime = Date.parse(freshServerTime);
    startupClockWarning = Number.isFinite(serverTime) && Math.abs(Date.now() - serverTime) > 5 * 60 * 1000;
    updateClock();
  }

  async function refreshDeviceRegistration() {
    if (!navigator.onLine || !runtimeConfig?.deviceToken) return;
    const refreshed = await bootstrapDevice(runtimeConfig.deviceToken);
    Object.assign(runtimeConfig, refreshed);
    if (window.kioskOfflineContext) Object.assign(window.kioskOfflineContext, refreshed);
    await saveRegistryConfig(runtimeConfig);
    applyRuntimeConfig(runtimeConfig, refreshed.serverTime);
    await window.SAOfflineAttendance?.refreshStatus?.();
  }

  function loadEngine() {
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = '../assets/js/kiosk_offline.js?v=59';
      script.onload = resolve;
      script.onerror = () => reject(new Error('The offline attendance engine could not be loaded.'));
      document.head.appendChild(script);
    });
  }

  function setResult(message, type) {
    result.innerHTML = '<span class="result-dot"></span><span></span>';
    result.lastElementChild.textContent = message;
    result.className = `result sr-only ${type || ''}`.trim();
    result.hidden = false;
  }

  function closeScanResult() {
    window.clearTimeout(scanResultTimer);
    activeForegroundEventId = '';
    scanResultModal.classList.remove('is-timing');
    if (scanResultModal.open) scanResultModal.close();
  }

  function showScanResult({ type = 'success', state, name, rollNo, className, section, message, autoClose = true }) {
    const safeType = ['pending', 'success', 'warning', 'error'].includes(type) ? type : 'success';
    const icon = safeType === 'pending' ? 'fa-spinner fa-spin' : (safeType === 'success' ? 'fa-check' : (safeType === 'warning' ? 'fa-hourglass-half' : 'fa-xmark'));
    scanResultVisual.className = `scan-result-visual ${safeType}`;
    scanResultIcon.className = `fa-solid ${icon}`;
    scanResultState.textContent = state || (safeType === 'success' ? 'SAVED ON THIS DEVICE' : (safeType === 'warning' ? 'ATTENTION' : 'SCAN REJECTED'));
    scanResultName.textContent = name || (safeType === 'error' ? 'Scan failed' : 'Scan saved');
    scanResultMeta.textContent = [rollNo, className, section].filter(Boolean).join(' · ');
    scanResultMessage.textContent = message || (safeType === 'success' ? 'Pending synchronization' : 'This scan was not accepted.');
    if (!scanResultModal.open) scanResultModal.showModal();
    scanResultModal.classList.remove('is-closing');
    scanResultModal.classList.remove('is-timing');
    window.clearTimeout(scanResultTimer);
    if (autoClose) {
      void scanResultModal.offsetWidth;
      scanResultModal.classList.add('is-timing');
      scanResultTimer = window.setTimeout(closeScanResult, scanResultDurationMs);
    }
  }

  scanResultClose.addEventListener('click', closeScanResult);
  scanResultModal.addEventListener('close', () => {
    window.clearTimeout(scanResultTimer);
    activeForegroundEventId = '';
    if (!input.disabled) input.focus({ preventScroll: true });
  });

  window.addEventListener('attendance-offline-status', event => {
    const detail = event.detail || {};
    if (typeof detail.attendanceClass === 'string') {
      selectedClass = detail.attendanceClass;
      const classCounts = Object.entries(detail.classCounts || {});
      studentCountScope.textContent = classCounts.length
        ? classCounts.map(([name, count]) => `${name}: ${count}`).join(' · ')
        : (selectedClass || 'All classes');
    }
    terminalOnline = Boolean(detail.online);
    renderTimeScheme(detail.attendancePolicy || null);
    const pending = Number(detail.pending || 0);
    const syncDelayed = pending > 0 && Number(detail.oldestPendingAgeMs || 0) >= 10 * 60 * 1000;
    status.className = 'status';
    queueSummary.textContent = `${pending} pending`;
    totalStudentCount.textContent = String(Number(detail.rosterCount || 0));
    pendingCount.textContent = String(pending);
    reviewCount.textContent = String(Number(detail.review || 0));
    markedCount.textContent = String(Number(detail.processed || 0));
    input.disabled = Boolean(detail.authenticationFailed || startupClockWarning);
    submitScan.disabled = Boolean(detail.authenticationFailed || startupClockWarning);
    if (detail.rosterGeneratedAt && lastSync.textContent === 'Waiting for first server sync') {
      lastSync.textContent = `Roster refreshed: ${formatTerminalTime(new Date(detail.rosterGeneratedAt))}`;
    }
    if (detail.rosterGeneratedAt) {
      rosterStatus.textContent = formatTerminalTime(new Date(detail.rosterGeneratedAt));
    }
    if (detail.authenticationFailed) {
      status.classList.add('failed');
      status.textContent = `Device authorization required • ${pending} saved`;
      setDeviceHealth('danger', 'AUTHORIZATION REQUIRED');
      setResult('This device credential has expired or been revoked. Reconnect it with a new setup key before scanning.', 'error');
    } else if (startupClockWarning) {
      status.classList.add('failed');
      status.textContent = 'Computer clock needs correction';
      setDeviceHealth('danger', 'CLOCK NEEDS CORRECTION');
    } else if (detail.storageWarning) {
      status.classList.add('failed');
      status.textContent = 'Local storage is nearly full — synchronize this device';
      setDeviceHealth('danger', 'STORAGE WARNING');
    } else if (!detail.online) {
      status.classList.add('offline');
      status.textContent = `Offline • ${pending} saved`;
      setDeviceHealth('warning', detail.rosterStale
        ? 'OFFLINE · ROSTER OVERDUE'
        : (detail.storagePersistenceWarning ? 'OFFLINE · STORAGE RISK' : 'OFFLINE · SAVING LOCALLY'));
    } else if (detail.rosterStale) {
      status.classList.add('offline');
      status.textContent = `Roster refresh overdue • ${pending} saved`;
      setDeviceHealth('warning', 'ROSTER OVERDUE');
    } else if (detail.policyWarning) {
      status.classList.add('offline');
      status.textContent = `${detail.online ? 'Online' : 'Offline'} • ${detail.policyWarning}`;
      setDeviceHealth('warning', 'SCHEDULE WARNING');
    } else if (syncDelayed) {
      status.classList.add('offline');
      status.textContent = `Online • ${pending} scan(s) have not synchronized for over 10 minutes`;
      setDeviceHealth('warning', 'SYNC DELAYED');
    } else if (detail.storagePersistenceWarning) {
      status.classList.add('offline');
      status.textContent = 'Local storage is not protected from browser cleanup';
      setDeviceHealth('warning', 'STORAGE NOT PROTECTED');
    } else {
      status.textContent = pending ? `Online • ${pending} synchronizing` : 'Online • synchronized';
      setDeviceHealth('', pending ? 'ONLINE · SYNCING' : 'DEVICE HEALTHY');
    }
    retrySync.hidden = pending === 0 || Boolean(detail.authenticationFailed);
  });

  window.addEventListener('attendance-offline-synced', event => {
    if (event.detail?.device_health?.clock_warning) {
      startupClockWarning = true;
      input.disabled = true;
      submitScan.disabled = true;
      status.className = 'status failed';
      status.textContent = 'Computer clock needs correction';
      setDeviceHealth('danger', 'CLOCK NEEDS CORRECTION');
      setResult('This computer clock differs from the server by more than five minutes. Correct the Windows date and time.', 'error');
      playFeedback('error');
      return;
    }
    const syncedAt = new Date();
    lastSyncTime.textContent = formatTerminalTime(syncedAt);
    lastSync.textContent = 'Attendance synchronized';
    const results = event.detail?.results || [];
    const foregroundResult = activeForegroundEventId
      ? results.find(item => String(item?.event_id || '') === activeForegroundEventId)
      : null;
    if (!foregroundResult) return;
    activeForegroundEventId = '';
    const latestMessage = foregroundResult.message || (foregroundResult.success ? 'Attendance synchronized.' : 'Attendance rejected.');
    const latestLog = foregroundResult.log || {};
    const retryable = !foregroundResult.success && Boolean(foregroundResult.retryable);
    setResult(latestMessage, foregroundResult.success ? 'success' : (retryable ? 'warning' : 'error'));
    const outOfTime = !foregroundResult.success && /outside|out of time|time window/i.test(latestMessage);
    const lateArrival = foregroundResult.success && latestLog.status === 'late' && foregroundResult.checkin;
    showScanResult({
      type: lateArrival || retryable ? 'warning' : (foregroundResult.success ? 'success' : 'error'),
      state: foregroundResult.success ? (foregroundResult.already ? 'ALREADY RECORDED' : (lateArrival ? 'LATE ARRIVAL' : 'ATTENDANCE MARKED')) : (retryable ? 'SYNC DELAYED' : (outOfTime ? 'OUT OF TIME' : 'SCAN REJECTED')),
      name: foregroundResult.name || (foregroundResult.success ? 'Attendance synchronized' : 'Scan failed'),
      rollNo: latestLog.roll_no || foregroundResult.roll_no || '',
      className: latestLog.class_name || foregroundResult.class_name || '',
      section: latestLog.section || foregroundResult.section || '',
      message: latestMessage
    });
    playFeedback(foregroundResult.success ? 'success' : (retryable ? 'warning' : 'error'), foregroundResult.name || '');
  });

  scanForm.addEventListener('submit', async event => {
    event.preventDefault();
    unlockAudio();
    let rollNo = input.value.trim();
    input.value = '';
    if (!rollNo) return;
    if (stripLeadingZeros) rollNo = rollNo.replace(/^0+/, '') || '0';
    try {
      const queued = await window.SAOfflineAttendance.queueScan(rollNo);
      const student = queued.student || null;
      if (queued.duplicate) {
        setResult(`${rollNo}: ${queued.localMessage}`, 'success');
        showScanResult({
          type: 'warning',
          state: 'DUPLICATE IGNORED',
          name: student?.name || 'Already scanned',
          rollNo,
          className: student?.class_name || '',
          section: student?.section || '',
          message: queued.localMessage
        });
        playFeedback('warning');
        return;
      }
      const studentMeta = [student?.name, student?.class_name, student?.section].filter(Boolean).join(' · ');
      const outcomeType = student && !queued.policyWarning ? 'success' : 'warning';
      const outcomeMessage = queued.policyWarning
        ? `${rollNo}: ${queued.policyWarning}`
        : (student
          ? `${studentMeta}: saved on this device.`
          : `${rollNo}: saved, but not found in the cached roster. The server will verify it.`);
      setResult(outcomeMessage, outcomeType);
      activeForegroundEventId = String(queued.event?.event_id || '');
      showScanResult({
        type: outcomeType,
        state: queued.localAction === 'checkout' ? 'CHECKOUT SAVED LOCALLY' : (queued.localAction === 'checkin' ? 'CHECK-IN SAVED LOCALLY' : 'SAVED FOR VERIFICATION'),
        name: student?.name || 'Unknown card',
        rollNo,
        className: student?.class_name || '',
        section: student?.section || '',
        message: queued.localMessage
      });
      playFeedback(student && !queued.policyWarning ? 'success' : 'warning', student?.name || '');
      if (terminalOnline) {
        window.SAOfflineAttendance.syncPending().then(data => {
          if (data?.offline && activeForegroundEventId === String(queued.event?.event_id || '')) activeForegroundEventId = '';
        }).catch(error => {
          activeForegroundEventId = '';
          if (error.status === 401) {
            setResult(error.message, 'error');
            showScanResult({ type: 'error', name: student?.name || 'Authorization required', rollNo, message: error.message });
            playFeedback('error');
            return;
          }
          const delayedMessage = `Saved locally. Synchronization is delayed: ${error.message || 'the attendance server is unavailable.'}`;
          setResult(delayedMessage, 'warning');
          showScanResult({ type: 'warning', state: 'SYNC DELAYED', name: student?.name || rollNo, rollNo, message: delayedMessage });
          playFeedback('warning');
        });
      }
    } catch (error) {
      const errorMessage = error.message || 'The scan could not be saved.';
      setResult(errorMessage, 'error');
      showScanResult({ type: 'error', name: 'Scan failed', rollNo, message: errorMessage });
      playFeedback('error');
    } finally {
      input.focus({ preventScroll: true });
    }
  });

  retrySync.addEventListener('click', () => {
    window.SAOfflineAttendance.recoverConnection().catch(error => setResult(error.message, 'error'));
  });

  async function openScanRecords(recordStatus) {
    const records = recordStatus === 'students'
      ? (await window.SAOfflineAttendance.getRosterStudents()).map(student => ({ roll_no: student.roll_no, student }))
      : await window.SAOfflineAttendance.getScanRecords(recordStatus);
    const labels = {
      students: ['Cached roster', 'Total students', 'Students currently available to this offline attendance terminal.'],
      pending: ['Terminal storage', 'Pending attendance', 'Saved locally and waiting for the attendance server.'],
      review: ['Needs attention', 'Attendance review', 'The server rejected these scans. Review the reason and correct attendance from the protected records screen if required.'],
      processed: ['Server verified', 'Marked attendance', 'These scans were accepted or recognized by the attendance server today.']
    };
    const [eyebrow, title, description] = labels[recordStatus] || labels.pending;
    queueModalEyebrow.textContent = eyebrow;
    queueModalTitle.textContent = title;
    queueModalDescription.textContent = description;
    const showingStudents = recordStatus === 'students';
    queueColumnTime.textContent = showingStudents ? 'Check-in' : 'Captured';
    queueColumnAction.textContent = showingStudents ? 'Check-out' : 'Action';
    queueColumnStatus.textContent = showingStudents ? 'Attendance' : 'Status / result';
    queueRows.replaceChildren();
    if (!records.length) {
      const row = queueRows.insertRow();
      const cell = row.insertCell();
      cell.colSpan = 4;
      cell.className = 'queue-empty';
      cell.textContent = showingStudents ? 'No students are cached on this terminal.' : `No ${recordStatus} attendance scans for today.`;
    } else {
      (showingStudents ? records : records.slice(0, 250)).forEach(item => {
        const row = queueRows.insertRow();
        const studentCell = row.insertCell();
        const studentName = document.createElement('strong');
        studentName.textContent = item.result_name || item.student?.name || 'Unknown student';
        const studentMeta = document.createElement('small');
        studentMeta.textContent = [item.roll_no, item.result_class || item.student?.class_name, item.result_section || item.student?.section].filter(Boolean).join(' · ');
        studentCell.append(studentName, studentMeta);
        row.insertCell().textContent = showingStudents ? (item.student?.checkin_time || '—') : (item.captured_at || 'Unknown');
        row.insertCell().textContent = showingStudents ? (item.student?.checkout_time || '—') : (item.result_action || item.action_hint || 'Server verification');
        const state = row.insertCell();
        state.textContent = showingStudents
          ? (item.student?.attendance_status || 'Not marked')
          : recordStatus === 'processed'
          ? (item.result_status || 'Processed')
          : (recordStatus === 'review' ? 'Review required' : `${Number(item.attempts || 0)} attempt(s)`);
        const detail = item.result_message || item.error || '';
        if (detail) {
          const message = document.createElement('small');
          message.textContent = detail;
          state.append(message);
        }
      });
    }
    queueModal.showModal();
  }

  const showRecords = recordStatus => openScanRecords(recordStatus).catch(error => setResult(error.message, 'error'));
  viewStudentsCard.addEventListener('click', () => showRecords('students'));
  viewQueue.addEventListener('click', () => showRecords('pending'));
  viewPendingCard.addEventListener('click', () => showRecords('pending'));
  viewReviewCard.addEventListener('click', () => showRecords('review'));
  viewMarkedCard.addEventListener('click', () => showRecords('processed'));
  queueModalClose.addEventListener('click', () => queueModal.close());

  window.addEventListener('focus', restoreScannerFocus);
  window.addEventListener('online', () => refreshDeviceRegistration().catch(error => {
    if (/invalid|expired|revoked/i.test(error.message || '')) {
      input.disabled = true;
      submitScan.disabled = true;
      setDeviceHealth('danger', 'AUTHORIZATION REQUIRED');
      setResult(error.message, 'error');
    }
  }));
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
      keepScreenAwake();
      restoreScannerFocus();
    }
  });
  setInterval(restoreScannerFocus, 2000);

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
    if (!window.indexedDB) {
      throw new Error('Durable local storage is unavailable. Enable browser storage before using this attendance terminal.');
    }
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
      navigator.serviceWorker.register('sw.js?v=59', { updateViaCache: 'none' }).then(registration => registration.update()).catch(console.error);
    }
    let config = await registryConfig();
    if (!config?.deviceToken || !config?.apiUrl) {
      document.getElementById('deviceName').textContent = 'New attendance terminal';
      setDeviceHealth('warning', 'SETUP REQUIRED');
      startupState.hidden = true;
      setup.hidden = false;
      return;
    }
    let freshServerTime = '';
    let startupServerReachable = navigator.onLine;
    if (navigator.onLine) {
      try {
        config = await bootstrapDevice(config.deviceToken, 4000);
        freshServerTime = config.serverTime;
        await saveRegistryConfig(config);
      } catch (error) {
        startupServerReachable = false;
        if (/invalid|revoked/i.test(error.message || '')) {
          await clearRegistryConfig();
          document.getElementById('deviceName').textContent = 'Reconnect attendance terminal';
          setDeviceHealth('warning', 'SETUP REQUIRED');
          startupState.hidden = true;
          setup.hidden = false;
          document.getElementById('setupError').textContent = 'This saved registration is no longer valid. Generate a new setup key and connect this device again.';
          document.getElementById('setupError').hidden = false;
          return;
        }
      }
    }
    runtimeConfig = config;
    applyRuntimeConfig(config, freshServerTime);
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone: config.timeZone || 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    });
    window.kioskOfflineContext = {
      ...config,
      selectedDate: formatter.format(new Date()),
      dynamicDate: true,
      canConfigure: false,
      serverReachable: startupServerReachable,
      clockAnchorValid: freshServerTime !== ''
    };
    document.getElementById('deviceName').textContent = config.deviceName || 'Registered attendance kiosk';
    document.body.classList.add('is-scanner');
    await loadEngine();
    await window.SAOfflineAttendance.initialize();
    startupState.hidden = true;
    scanner.hidden = false;
    if (location.hash === '#needs-review') showRecords('review');
    await keepScreenAwake();
    if (location.hash !== '#needs-review') input.focus({ preventScroll: true });
  })().catch(error => {
    setDeviceHealth('danger', 'STARTUP FAILED');
    startupState.hidden = true;
    setup.hidden = false;
    setup.textContent = error.message || 'The offline kiosk could not start.';
  });

  updateClock();
  setInterval(updateClock, 1000);
  setInterval(() => refreshDeviceRegistration().catch(console.error), 12 * 60 * 60 * 1000);
})();
