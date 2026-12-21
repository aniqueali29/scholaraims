// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');

test.describe('Offline attendance browser storage', () => {
  test('ignores interleaved repeat scans inside the configured debounce window', async ({ page, context }) => {
    const selectedDate = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    await page.route('http://offline-attendance.test/', route => route.fulfill({ status: 200, contentType: 'text/html', body: '<html></html>' }));
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(date => {
      window.kioskOfflineContext = {
        institutionId: 970001, sessionId: 970002, selectedDate: date,
        scanDebounceSeconds: 10, serverReachable: false
      };
    }, selectedDate);
    await context.setOffline(true);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    const result = await page.evaluate(async () => {
      await window.SAOfflineAttendance.initialize();
      const first = await window.SAOfflineAttendance.queueScan('E2E_TEST_REPEAT_A');
      await window.SAOfflineAttendance.queueScan('E2E_TEST_REPEAT_B');
      const repeated = await window.SAOfflineAttendance.queueScan('E2E_TEST_REPEAT_A');
      return {
        first: first.duplicate || false,
        repeated: repeated.duplicate || false,
        pending: (await window.SAOfflineAttendance.getPendingScans()).length
      };
    });
    expect(result).toEqual({ first: false, repeated: true, pending: 2 });
  });

  test('classifies a cached checked-in student as an offline checkout', async ({ page, context }) => {
    const selectedDate = '2026-12-03';
    await page.route('http://offline-lifecycle.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.goto('http://offline-lifecycle.test/');
    await page.evaluate(date => {
      window.kioskOfflineContext = {
        institutionId: 900101,
        sessionId: 900102,
        selectedDate: date,
        timeZone: 'Asia/Karachi',
        serverReachable: false
      };
    }, selectedDate);
    await context.setOffline(true);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    await page.evaluate(async date => {
      await window.SAOfflineAttendance.initialize();
      await new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-900101-900102', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const tx = open.result.transaction(['roster', 'meta'], 'readwrite');
          tx.objectStore('roster').put({
            roll_no: 'E2E_CHECKOUT_001', name: 'E2E Checked In Student', class_name: '1st Year',
            attendance_status: 'present', checkin_time: '09:10:00', checkout_time: ''
          });
          tx.objectStore('meta').put({
            key: 'roster', date, generated_at: new Date().toISOString(), attendance_classes: ['1st Year'],
            attendance_policy: {
              enabled: true, working_day: true, checkin_start: '09:00:00', checkin_end: '12:44:59',
              late_starts_at: '09:30:00', checkout_start: '12:45:00', checkout_end: '14:00:00'
            }
          });
          tx.oncomplete = resolve;
          tx.onerror = () => reject(tx.error);
        };
      });
    }, selectedDate);

    const result = await page.evaluate(async date => {
      const queued = await window.SAOfflineAttendance.queueScan('E2E_CHECKOUT_001', `${date} 13:00:00`);
      const stored = await new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-900101-900102', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const tx = open.result.transaction(['roster', 'scans'], 'readonly');
          const studentRequest = tx.objectStore('roster').get('E2E_CHECKOUT_001');
          const scanRequest = tx.objectStore('scans').get(queued.event.event_id);
          tx.oncomplete = () => resolve({ student: studentRequest.result, scan: scanRequest.result });
          tx.onerror = () => reject(tx.error);
        };
      });
      return { queued, stored };
    }, selectedDate);
    expect(result.queued.localAction).toBe('checkout');
    expect(result.stored.scan.action_hint).toBe('checkout');
    expect(result.stored.student.checkout_time).toBe('13:00:00');
  });

  test('queues a scan in IndexedDB and retains a processed receipt after reconnect sync', async ({ page, context }) => {
    const selectedDate = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    await page.route('http://offline-attendance.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(date => {
      window.kioskOfflineContext = {
        institutionId: 900001,
        sessionId: 900002,
        selectedDate: date,
        csrfToken: 'E2E_TEST_CSRF',
        timeZone: 'Asia/Karachi',
        deviceToken: 'A'.repeat(43),
        apiUrl: 'http://offline-attendance.test/api'
      };
    }, selectedDate);
    await context.setOffline(true);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    await page.evaluate(() => window.SAOfflineAttendance.initialize());

    const queued = await page.evaluate(async () => {
      await window.SAOfflineAttendance.queueScan('E2E_TEST_OFFLINE_001');
      const dbName = 'scholaraims-attendance-900001-900002';
      return new Promise((resolve, reject) => {
        const open = indexedDB.open(dbName, 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const count = open.result.transaction('scans', 'readonly').objectStore('scans').index('status').count('pending');
          count.onerror = () => reject(count.error);
          count.onsuccess = () => resolve(count.result);
        };
      });
    });
    expect(queued).toBe(1);

    await page.route('**/api', async route => {
      const body = route.request().postData() || '';
      const payload = JSON.parse(body || '{}');
      const isRoster = payload.action === 'roster';
      const eventId = payload.events?.[0]?.event_id || '';
      expect(route.request().headers().authorization).toBe(`Bearer ${'A'.repeat(43)}`);
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify(isRoster ? {
          success: true,
          date: selectedDate,
          roster_version: 'E2E_TEST_VERSION',
          generated_at: new Date().toISOString(),
          students: []
        } : {
          success: true,
          results: [{
            success: true,
            checkin: true,
            offline_sync: true,
            event_id: eventId
          }]
        })
      });
    });
    await page.evaluate(() => {
      const originalFetch = window.fetch.bind(window);
      window.fetch = (input, init) => originalFetch(new URL(String(input), 'http://offline-attendance.test/'), init);
    });
    await context.setOffline(false);
    await page.evaluate(() => window.SAOfflineAttendance.syncPending());

    await expect.poll(() => page.evaluate(async () => {
      const dbName = 'scholaraims-attendance-900001-900002';
      return new Promise((resolve, reject) => {
        const open = indexedDB.open(dbName, 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('scans', 'readonly').objectStore('scans').getAll();
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result.map(item => item.status));
        };
      });
    })).toEqual(['processed']);
  });

  test('orders the complete backlog before sending 100-event batches', async ({ page }) => {
    const selectedDate = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    const received = [];
    await page.route('http://offline-attendance.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.route('**/api', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      if (payload.action === 'sync') received.push(...payload.events.map(event => event.captured_at));
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify(payload.action === 'roster' ? {
          success: true, date: selectedDate, roster_version: 'E2E_TEST_ORDER', generated_at: new Date().toISOString(), students: []
        } : {
          success: true,
          results: payload.events.map(event => ({ success: true, event_id: event.event_id }))
        })
      });
    });
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(date => {
      window.kioskOfflineContext = {
        institutionId: 940001, sessionId: 940002, selectedDate: date,
        deviceToken: 'D'.repeat(43), apiUrl: 'http://offline-attendance.test/api'
      };
    }, selectedDate);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    await page.evaluate(async date => {
      await window.SAOfflineAttendance.initialize();
      for (let index = 100; index >= 0; index--) {
        const hour = String(Math.floor(index / 60)).padStart(2, '0');
        const minute = String(index % 60).padStart(2, '0');
        await window.SAOfflineAttendance.queueScan(`E2E_TEST_ORDER_${index}`, `${date} ${hour}:${minute}:00`);
      }
      await Promise.all([
        window.SAOfflineAttendance.syncPending(),
        window.SAOfflineAttendance.syncPending()
      ]);
    }, selectedDate);

    await expect.poll(() => received.length).toBe(101);
    expect(received).toEqual([...received].sort());
  });

  test('keeps retryable server failures pending in IndexedDB', async ({ page }) => {
    const selectedDate = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    await page.route('http://offline-attendance.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.route('**/api', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify(payload.action === 'roster' ? {
          success: true, date: selectedDate, roster_version: 'E2E_TEST_RETRY', generated_at: new Date().toISOString(), students: []
        } : {
          success: true,
          results: payload.events.map(event => ({
            success: false, retryable: true, event_id: event.event_id, message: 'Temporary database contention.'
          }))
        })
      });
    });
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(date => {
      window.kioskOfflineContext = {
        institutionId: 950001, sessionId: 950002, selectedDate: date,
        deviceToken: 'E'.repeat(43), apiUrl: 'http://offline-attendance.test/api'
      };
    }, selectedDate);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    const stored = await page.evaluate(async () => {
      await window.SAOfflineAttendance.initialize();
      await window.SAOfflineAttendance.queueScan('E2E_TEST_RETRY_001');
      await window.SAOfflineAttendance.syncPending();
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-950001-950002', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('scans', 'readonly').objectStore('scans').getAll();
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result[0]);
        };
      });
    });

    expect(stored.status).toBe('pending');
    expect(stored.attempts).toBe(1);
    expect(stored.error).toContain('Temporary database contention');
  });

  test('migrates an unsynchronized legacy session queue into device-stable storage', async ({ page, context }) => {
    await page.route('http://offline-attendance.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(async () => {
      await new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-960001-960002', 1);
        open.onupgradeneeded = () => {
          const scans = open.result.createObjectStore('scans', { keyPath: 'event_id' });
          scans.createIndex('status', 'status', { unique: false });
          scans.createIndex('captured_at', 'captured_at', { unique: false });
          open.result.createObjectStore('roster', { keyPath: 'roll_no' });
          open.result.createObjectStore('meta', { keyPath: 'key' });
        };
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const tx = open.result.transaction('scans', 'readwrite');
          tx.objectStore('scans').put({
            event_id: '96000000-0000-4000-8000-000000000001',
            roll_no: 'E2E_TEST_ROLLOVER_001',
            captured_at: '2026-12-01 09:00:00',
            status: 'pending', attempts: 0, error: ''
          });
          tx.oncomplete = () => { open.result.close(); resolve(); };
          tx.onerror = () => reject(tx.error);
        };
      });
      window.kioskOfflineContext = {
        institutionId: 960001,
        sessionId: 960003,
        deviceId: 960004,
        selectedDate: '2026-12-02',
        deviceToken: 'G'.repeat(43),
        apiUrl: 'http://offline-attendance.test/api'
      };
    });
    await context.setOffline(true);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    const migrated = await page.evaluate(async () => {
      await window.SAOfflineAttendance.initialize();
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-960001-device-960004', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('scans', 'readonly').objectStore('scans').get('96000000-0000-4000-8000-000000000001');
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result || null);
        };
      });
    });
    expect(migrated).toMatchObject({ roll_no: 'E2E_TEST_ROLLOVER_001', status: 'pending' });
  });

  test('marks a recent roster stale when it belongs to the previous attendance date', async ({ page, context }) => {
    const formatter = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    });
    const selectedDate = formatter.format(new Date());
    const previousDate = formatter.format(new Date(Date.now() - 24 * 60 * 60 * 1000));
    await page.route('http://offline-attendance.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(date => {
      window.kioskOfflineContext = {
        institutionId: 970001,
        sessionId: 970002,
        selectedDate: date,
        dynamicDate: true,
        timeZone: 'Asia/Karachi',
        deviceToken: 'L'.repeat(43),
        apiUrl: 'http://offline-attendance.test/api'
      };
    }, selectedDate);
    await context.setOffline(true);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    const result = await page.evaluate(async previousRosterDate => {
      await window.SAOfflineAttendance.initialize();
      await new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-970001-970002', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const tx = open.result.transaction('meta', 'readwrite');
          tx.objectStore('meta').put({
            key: 'roster', date: previousRosterDate, generated_at: new Date().toISOString(), version: 'E2E_TEST_YESTERDAY',
            attendance_policy: { enabled: true, working_day: false }
          });
          tx.oncomplete = resolve;
          tx.onerror = () => reject(tx.error);
        };
      });
      const status = await new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('Roster status was not published.')), 2000);
        window.addEventListener('attendance-offline-status', event => {
          clearTimeout(timeout);
          resolve(event.detail);
        }, { once: true });
        window.SAOfflineAttendance.refreshStatus().catch(reject);
      });
      const scan = await window.SAOfflineAttendance.queueScan('E2E_TEST_YESTERDAY_001');
      return { status, scan };
    }, previousDate);
    expect(result.status.rosterDate).toBe(previousDate);
    expect(result.status.rosterStale).toBe(true);
    expect(result.status.attendancePolicy).toBeNull();
    expect(result.scan.localAction).toBe('verification');
  });

  test('accepts late check-in and queues out-of-window scans for authoritative verification', async ({ page }) => {
    await page.route('http://offline-attendance.test/**', async route => {
      if (route.request().url() === 'http://offline-attendance.test/') {
        await route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><html><body></body></html>' });
        return;
      }
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          date: '2026-12-03',
          roster_version: 'E2E_TEST_POLICY',
          generated_at: new Date().toISOString(),
          students: [{ roll_no: 'E2E_TEST_POLICY_001', name: 'Policy Student' }],
          attendance_policy: {
            enabled: true,
            working_day: true,
            checkin_start: '09:00:00',
            checkin_end: '09:31:00',
            late_starts_at: '09:30:00',
            checkout_start: '10:20:00',
            checkout_end: '12:15:00'
          }
        })
      });
    });
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(() => {
      window.kioskOfflineContext = {
        institutionId: 980001,
        sessionId: 980002,
        selectedDate: '2026-12-03',
        dynamicDate: false,
        timeZone: 'Asia/Karachi',
        deviceToken: 'P'.repeat(43),
        apiUrl: 'http://offline-attendance.test/api'
      };
    });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    const queueResult = await page.evaluate(async () => {
      await window.SAOfflineAttendance.initialize();
      await window.SAOfflineAttendance.refreshRoster();
      const currentNow = Date.now;
      Date.now = () => currentNow() - 11 * 60 * 1000;
      let queued;
      let earlyCheckout;
      let gapScan;
      let lateExit;
      try {
        gapScan = await window.SAOfflineAttendance.queueScan('E2E_TEST_POLICY_001', '2026-12-03 09:45:00');
        queued = await window.SAOfflineAttendance.queueScan('E2E_TEST_POLICY_001', '2026-12-03 09:31:00');
        earlyCheckout = await window.SAOfflineAttendance.queueScan('E2E_TEST_POLICY_001', '2026-12-03 10:00:00');
        lateExit = await window.SAOfflineAttendance.queueScan('E2E_TEST_POLICY_001', '2026-12-03 15:00:00');
      } finally {
        Date.now = currentNow;
      }
      const published = new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('Delayed queue health was not published.')), 2000);
        window.addEventListener('attendance-offline-status', event => {
          clearTimeout(timeout);
          resolve(event.detail);
        }, { once: true });
      });
      await window.SAOfflineAttendance.refreshStatus();
      return { queued, earlyCheckout, gapScan, lateExit, status: await published };
    });
    expect(queueResult.queued.policyWarning).toBe('');
    expect(queueResult.queued.localAction).toBe('checkin');
    expect(queueResult.queued.localMessage).toContain('Late check-in');
    expect(queueResult.earlyCheckout.localAction).toBe('verification');
    expect(queueResult.gapScan.localAction).toBe('verification');
    expect(queueResult.gapScan.policyWarning).toContain('server will verify');
    expect(queueResult.lateExit.localAction).toBe('verification');
    expect(queueResult.lateExit.policyWarning).toContain('exit authorization');
    expect(queueResult.status.oldestPendingAgeMs).toBeGreaterThanOrEqual(10 * 60 * 1000);
    await expect.poll(() => page.evaluate(async () => {
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-980001-980002', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('scans', 'readonly').objectStore('scans').getAll();
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result.length);
        };
      });
    })).toBe(4);
  });

  test('standalone kiosk shell cold-starts after the network is disconnected', async ({ playwright, baseURL }) => {
    const context = await playwright.chromium.launchPersistentContext('', { baseURL, channel: process.env.E2E_SYNC_CHANNEL || 'chrome', headless: true });
    try {
    const page = await context.newPage();
    // Chromium may disable Background Sync in private contexts. Keep native checks by default.
    if (process.env.E2E_SIMULATE_BACKGROUND_SYNC === '1') {
      await page.addInitScript(() => {
        const tags = new Set();
        const sync = {
          async register(tag) { tags.add(tag); },
          async getTags() { return Array.from(tags); },
        };
        Object.defineProperty(ServiceWorkerRegistration.prototype, 'sync', { get: () => sync });
      });
    }
    await page.route('**/attendance_kiosk_api.php', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      if (payload.action === 'roster') {
        await route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({
            success: true,
            date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi' }).format(new Date()),
            roster_version: 'E2E_TEST_COLD_START',
            generated_at: new Date().toISOString(),
            attendance_class: '1st Year, 3rd Year',
            attendance_classes: ['1st Year', '3rd Year'],
            class_counts: { '1st Year': 1, '3rd Year': 0 },
            attendance_policy: {
              enabled: true,
              working_day: true,
              checkin_start: '00:00:00',
              checkin_end: '23:58:59',
              late_starts_at: '00:01:00',
              checkout_start: '23:59:00',
              checkout_end: '23:59:59'
            },
            students: [
              { roll_no: '54321', name: 'E2E TEST ONLINE STUDENT', class_name: '1st Year' }
            ]
          })
        });
        return;
      }
      if (payload.action === 'sync') {
        await new Promise(resolve => setTimeout(resolve, 300));
        await route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({
            success: true,
            results: (payload.events || []).map(event => ({
              success: true,
              checkin: true,
              event_id: event.event_id,
              name: event.roll_no === '54321' ? 'E2E TEST ONLINE STUDENT' : 'E2E TEST COLD START STUDENT',
              message: 'LATE CHECK-IN recorded successfully!',
              log: { roll_no: event.roll_no, class_name: '1st Year', status: 'late' }
            }))
          })
        });
        return;
      }
      if (payload.action !== 'bootstrap') return route.continue();
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          institution_id: 910001,
          session_id: 910002,
          device_id: 910003,
          device_name: 'E2E_TEST Offline Gate',
          institution_name: 'E2E Offline Polytechnic',
          institution_logo_url: new URL('student_management/assets/img/scholaraims_logo.png', test.info().project.use.baseURL).href,
          institution_favicon_url: new URL('student_management/assets/img/scholaraims_favicon.png', test.info().project.use.baseURL).href,
          api_url: route.request().url(),
          app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
          time_zone: 'Asia/Karachi',
          server_time: new Date().toISOString(),
          scanner_settings: { scan_debounce_seconds: 10, scan_result_popup_seconds: 7, usb_strip_leading_zeros: true, sound_tone: 'muted', attendance_class: '1st Year, 3rd Year', attendance_classes: ['1st Year', '3rd Year'] }
        })
      });
    });
    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    const selectedDate = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    await page.evaluate(async config => {
      await new Promise((resolve, reject) => {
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
    }, {
      institutionId: 910001,
      sessionId: 910002,
      deviceId: 910003,
      deviceName: 'E2E_TEST Offline Gate',
      institutionName: 'E2E Offline Polytechnic',
      institutionLogoUrl: new URL('student_management/assets/img/scholaraims_logo.png', test.info().project.use.baseURL).href,
      institutionFaviconUrl: new URL('student_management/assets/img/scholaraims_favicon.png', test.info().project.use.baseURL).href,
      deviceToken: 'A'.repeat(43),
      apiUrl: new URL('student_management/attendance_kiosk_api.php', test.info().project.use.baseURL).href,
      appUrl: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
      timeZone: 'Asia/Karachi',
      selectedDate
    });
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#scanner')).toBeVisible();
    await expect(page.locator('#deviceName')).toContainText('E2E_TEST Offline Gate');
    await expect(page.locator('#terminalClock')).not.toHaveText('--');
    await expect(page.locator('#deviceState')).toContainText('STORAGE NOT PROTECTED');
    await expect(page.locator('#networkStatus')).toHaveAttribute('aria-live', 'polite');
    await expect(page.locator('#queueSummary')).toContainText('0 pending');
    await expect(page.locator('#totalStudentCount')).toHaveText('1');
    await expect(page.locator('#studentCountScope')).toHaveText('1st Year: 1 · 3rd Year: 0');
    await page.locator('#viewStudentsCard').click();
    await expect(page.locator('#queueModalTitle')).toHaveText('Total students');
    await expect(page.locator('#queueRows')).toContainText('E2E TEST ONLINE STUDENT');
    await expect(page.locator('#queueRows')).toContainText('54321');
    await page.locator('#queueModalClose').click();
    await expect(page.getByRole('link', { name: 'Attendance records' })).toHaveAttribute('href', '../index.php?module=global_attendance_records.php');
    await expect(page.locator('#timeScheme')).toBeVisible();
    await expect(page.locator('#onTimeRange')).toHaveText('12:00 AM – 12:01 AM');
    await expect(page.locator('#lateRange')).toHaveText('12:01 AM – 11:58 PM');
    await expect(page.locator('#checkoutRange')).toHaveText('11:59 PM – 11:59 PM');
    await page.evaluate(() => {
      window.__scanResultStates = [];
      new MutationObserver(() => window.__scanResultStates.push(document.getElementById('scanResultState').textContent))
        .observe(document.getElementById('scanResultState'), { childList: true, subtree: true });
    });
    await page.locator('#cardInput').fill('54321');
    await page.getByRole('button', { name: 'Submit' }).click();
    await expect(page.locator('#scanResultModal')).toBeVisible();
    await expect(page.locator('#scanResultState')).toHaveText('CHECK-IN SAVED LOCALLY');
    await expect(page.locator('#scanResultVisual')).toHaveClass(/success/);
    await expect(page.locator('#scanResultState')).toHaveText('LATE ARRIVAL');
    await expect(page.locator('#scanResultMessage')).toHaveText('LATE CHECK-IN recorded successfully!');
    await expect(page.locator('#scanResultName')).toHaveText('E2E TEST ONLINE STUDENT');
    const onlineStates = await page.evaluate(() => window.__scanResultStates);
    expect(onlineStates).toContain('CHECK-IN SAVED LOCALLY');
    await page.locator('#scanResultClose').click();
    await expect(page.locator('#markedCount')).toHaveText('1');
    await page.locator('#viewMarkedCard').click();
    await expect(page.locator('#queueModalTitle')).toHaveText('Marked attendance');
    await expect(page.locator('#queueRows')).toContainText('E2E TEST ONLINE STUDENT');
    await expect(page.locator('#queueRows')).toContainText('LATE CHECK-IN recorded successfully!');
    await page.locator('#queueModalClose').click();
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('attendance-offline-synced', {
      detail: { success: true, results: [{ success: true, event_id: 'old-background-event', message: 'Old scan synchronized.' }] }
    })));
    await expect(page.locator('#scanResultModal')).toBeHidden();
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('attendance-offline-status', {
      detail: { online: true, pending: 2, failed: 0, oldestPendingAgeMs: 11 * 60 * 1000 }
    })));
    await expect(page.locator('#deviceState')).toHaveText('SYNC DELAYED');
    await page.evaluate(() => navigator.serviceWorker.ready);

    await page.unroute('**/attendance_kiosk_api.php');
    await page.route('**/attendance_kiosk_api.php', async route => {
      await new Promise(resolve => setTimeout(resolve, 6000));
      await route.abort('internetdisconnected').catch(() => {});
    });
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#startupState')).toBeVisible();
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 7000 });
    await expect(page.locator('#deviceState')).toContainText('OFFLINE');
    await page.unrouteAll({ behavior: 'wait' });
    await context.setOffline(true);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#institutionName')).toHaveText('E2E Offline Polytechnic');
    await expect(page.locator('#institutionLogo')).toHaveAttribute('src', /scholaraims_logo\.png$/);
    await expect(page.locator('#institutionFavicon')).toHaveAttribute('href', /scholaraims_favicon\.png$/);
    await expect(page.locator('#deviceState')).toContainText('OFFLINE');
    await expect(page.locator('#totalStudentCount')).toHaveText('1');
    await page.locator('#cardInput').fill('00012345');
    await page.getByRole('button', { name: 'Submit' }).click();
    await expect(page.locator('#scanResultState')).toHaveText('SCAN REJECTED');
    await expect(page.locator('#scanResultMessage')).toContainText('not in the cached roster for 1st Year, 3rd Year');
    await expect(page.locator('#queueSummary')).toContainText('0 pending');
    await page.locator('#scanResultClose').click();
    await page.locator('#cardInput').fill('00054321');
    await page.getByRole('button', { name: 'Submit' }).click();
    await expect(page.locator('#queueSummary')).toContainText('1 pending');
    await expect(page.locator('#scanResultModal')).toBeVisible();
    await expect(page.locator('#scanResultState')).toHaveText('CHECK-IN SAVED LOCALLY');
    await expect(page.locator('#scanResultName')).toHaveText('E2E TEST ONLINE STUDENT');
    await expect(page.locator('#scanResultMeta')).toContainText('54321');
    await expect(page.locator('#scanResultModal')).toHaveCSS('--scan-result-duration', '7000ms');
    await page.locator('#scanResultClose').click();
    await expect.poll(() => page.evaluate(async () => {
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-910001-device-910003', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const count = open.result.transaction('scans', 'readonly').objectStore('scans').index('status').count('pending');
          count.onerror = () => reject(count.error);
          count.onsuccess = () => resolve(count.result);
        };
      });
    })).toBe(1);
    await page.locator('#cardInput').fill('00054321');
    await page.getByRole('button', { name: 'Submit' }).click();
    await expect(page.locator('#result')).toContainText(/duplicate scan ignored/i);
    await expect.poll(() => page.evaluate(async () => {
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-910001-device-910003', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('scans', 'readonly').objectStore('scans').index('status').getAll('pending');
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result.map(scan => scan.roll_no));
        };
      });
    })).toEqual(['54321']);
    const backgroundSync = await page.evaluate(async () => {
      const registration = await navigator.serviceWorker.ready;
      return { supported: Boolean(registration.sync), tags: registration.sync ? await registration.sync.getTags() : [] };
    });
    expect(backgroundSync.supported).toBe(true);
    expect(backgroundSync.tags).toContain('scholaraims-attendance-sync');

    await page.route('**/attendance_kiosk_api.php', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify(payload.action === 'roster' ? {
          success: true,
          date: selectedDate,
          roster_version: 'E2E_TEST_RECONNECTED',
          generated_at: new Date().toISOString(),
          attendance_class: '1st Year, 3rd Year',
          attendance_classes: ['1st Year', '3rd Year'],
          class_counts: { '1st Year': 1, '3rd Year': 0 },
          attendance_policy: {
            enabled: true, working_day: true, checkin_start: '00:00:00', checkin_end: '23:58:59',
            late_starts_at: '00:01:00', checkout_start: '23:59:00', checkout_end: '23:59:59'
          },
          students: [{ roll_no: '54321', name: 'E2E TEST ONLINE STUDENT', class_name: '1st Year' }]
        } : {
          success: true,
          results: (payload.events || []).map(event => ({
            success: true, checkin: true, event_id: event.event_id, name: 'E2E TEST ONLINE STUDENT',
            message: 'LATE CHECK-IN recorded successfully!',
            log: { roll_no: event.roll_no, class_name: '1st Year', status: 'late' }
          }))
        })
      });
    });
    await context.setOffline(false);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await expect(page.locator('#pendingCount')).toHaveText('0', { timeout: 10000 });
    await expect(page.locator('#deviceState')).toContainText('STORAGE NOT PROTECTED');
    await expect(page.locator('#scanResultModal')).toBeHidden();
    } finally {
      await context.close();
    }
  });

  test('a new PC can pair from the standalone app with only a device setup key', async ({ page }) => {
    const setupKey = 'B'.repeat(43);
    const deviceToken = 'F'.repeat(43);
    const rotatedToken = 'R'.repeat(43);
    let bootstrapRequests = 0;
    await page.route('**/attendance_kiosk_api.php', async route => {
      const action = JSON.parse(route.request().postData() || '{}').action;
      const authorization = route.request().headers().authorization;
      if (action === 'bootstrap') {
        const expectedToken = bootstrapRequests === 0 ? setupKey : deviceToken;
        expect(authorization).toBe(`Bearer ${expectedToken}`);
      } else {
        expect([`Bearer ${deviceToken}`, `Bearer ${rotatedToken}`]).toContain(authorization);
      }
      if (action === 'bootstrap') bootstrapRequests++;
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify(action === 'roster' ? {
          success: true,
          date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi' }).format(new Date()),
          roster_version: 'E2E_TEST_NEW_PC',
          generated_at: new Date().toISOString(),
          students: []
        } : {
          success: true,
          institution_id: 920001,
          session_id: 920002,
          device_id: 920003,
          device_name: 'E2E_TEST Newly Paired Gate',
          institution_name: 'E2E Test Polytechnic',
          institution_logo_url: new URL('student_management/assets/img/scholaraims_logo.png', test.info().project.use.baseURL).href,
          institution_favicon_url: new URL('student_management/assets/img/scholaraims_favicon.png', test.info().project.use.baseURL).href,
          device_token: bootstrapRequests >= 3 ? rotatedToken : deviceToken,
          api_url: route.request().url(),
          app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
          time_zone: 'Asia/Karachi'
        })
      });
    });
    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#setupRequired')).toBeVisible();
    await page.locator('#setupKey').fill(setupKey);
    await page.getByRole('button', { name: 'Connect device' }).click();
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#deviceName')).toContainText('E2E_TEST Newly Paired Gate');
    await expect(page.locator('#institutionName')).toHaveText('E2E Test Polytechnic');
    await expect(page.locator('#institutionLogo')).toHaveAttribute('src', /scholaraims_logo\.png$/);
    await expect(page.locator('#institutionFavicon')).toHaveAttribute('href', /scholaraims_favicon\.png$/);
    expect(bootstrapRequests).toBeGreaterThan(0);
    await expect.poll(() => page.evaluate(async () => {
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-registry', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('config', 'readonly').objectStore('config').get('current');
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result?.deviceToken || '');
        };
      });
    })).toBe(deviceToken);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    await expect.poll(() => page.evaluate(async () => {
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-registry', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const request = open.result.transaction('config', 'readonly').objectStore('config').get('current');
          request.onerror = () => reject(request.error);
          request.onsuccess = () => resolve(request.result?.deviceToken || '');
        };
      });
    })).toBe(rotatedToken);
  });

  test('a rejected scan shows its reason and remains available from the review card', async ({ page }) => {
    const deviceToken = 'C'.repeat(43);
    const rollNo = 'E2E_TEST_REJECTED_001';
    const rejection = 'Attendance is outside the configured check-in and check-out windows.';
    await page.route('**/attendance_kiosk_api.php', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      const response = payload.action === 'roster' ? {
        success: true,
        date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi' }).format(new Date()),
        roster_version: 'E2E_TEST_REJECTION',
        generated_at: new Date().toISOString(),
        students: [{ roll_no: rollNo, name: 'E2E TEST REJECTED STUDENT' }]
      } : payload.action === 'sync' ? {
        success: true,
        results: [{
          success: false,
          retryable: false,
          event_id: payload.events[0].event_id,
          message: rejection
        }]
      } : {
        success: true,
        institution_id: 930001,
        session_id: 930002,
        device_id: 930003,
        device_name: 'E2E_TEST Review Gate',
        api_url: route.request().url(),
        app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
        time_zone: 'Asia/Karachi'
      };
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify(response)
      });
    });

    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await page.locator('#setupKey').fill(deviceToken);
    await page.getByRole('button', { name: 'Connect device' }).click();
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await page.locator('#cardInput').fill(rollNo);
    await page.locator('#cardInput').press('Enter');

    await expect(page.locator('#scanResultState')).toHaveText('OUT OF TIME');
    await expect(page.locator('#scanResultMessage')).toHaveText(rejection);
    await expect(page.locator('#pendingCount')).toHaveText('0');
    await expect(page.locator('#reviewCount')).toHaveText('1');
    await page.locator('#viewReviewCard').click();
    await expect(page.locator('#queueModalTitle')).toHaveText('Attendance review');
    await expect(page.locator('#queueRows')).toContainText('E2E TEST REJECTED STUDENT');
    await expect(page.locator('#queueRows')).toContainText(rejection);
  });

  test('a runtime credential rejection stops new scans and requests reauthorization', async ({ page }) => {
    const setupKey = 'H'.repeat(43);
    const deviceToken = 'I'.repeat(43);
    const rollNo = 'E2E_TEST_REVOKED_001';
    await page.route('**/attendance_kiosk_api.php', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      if (payload.action === 'sync') {
        await route.fulfill({
          status: 401,
          contentType: 'application/json',
          body: JSON.stringify({ success: false, message: 'This kiosk device is invalid, expired, or has been revoked.' })
        });
        return;
      }
      const response = payload.action === 'roster' ? {
        success: true,
        date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi' }).format(new Date()),
        roster_version: 'E2E_TEST_REVOKED',
        generated_at: new Date().toISOString(),
        students: [{ roll_no: rollNo, name: 'E2E TEST REVOKED STUDENT' }]
      } : {
        success: true,
        institution_id: 940001,
        session_id: 940002,
        device_id: 940003,
        device_name: 'E2E_TEST Revoked Gate',
        device_token: deviceToken,
        api_url: route.request().url(),
        app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
        time_zone: 'Asia/Karachi',
        server_time: new Date().toISOString()
      };
      await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(response) });
    });

    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await page.locator('#setupKey').fill(setupKey);
    await page.getByRole('button', { name: 'Connect device' }).click();
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await page.locator('#cardInput').fill(rollNo);
    await page.locator('#cardInput').press('Enter');

    await expect(page.locator('#deviceState')).toHaveText('AUTHORIZATION REQUIRED');
    await expect(page.locator('#networkStatus')).toContainText('Device authorization required');
    await expect(page.locator('#cardInput')).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Submit' })).toBeDisabled();
    await expect(page.locator('#queueSummary')).toContainText('1 pending');
  });

  test('a rejected saved credential is cleared before reconnecting the terminal', async ({ page }) => {
    await page.route('**/attendance_kiosk_api.php', route => route.fulfill({
      status: 401,
      contentType: 'application/json',
      body: JSON.stringify({ success: false, message: 'This kiosk device is invalid, expired, or has been revoked.' })
    }));
    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await page.evaluate(async () => {
      const db = await new Promise((resolve, reject) => {
        const request = indexedDB.open('scholaraims-attendance-registry', 1);
        request.onupgradeneeded = () => request.result.createObjectStore('config', { keyPath: 'key' });
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
      });
      await new Promise((resolve, reject) => {
        const tx = db.transaction('config', 'readwrite');
        tx.objectStore('config').put({ key: 'current', deviceToken: 'R'.repeat(43), apiUrl: 'attendance_kiosk_api.php' });
        tx.oncomplete = resolve;
        tx.onerror = () => reject(tx.error);
      });
      db.close();
    });
    await page.reload({ waitUntil: 'domcontentloaded' });

    await expect(page.locator('#deviceState')).toHaveText('SETUP REQUIRED');
    await expect(page.locator('#deviceName')).toHaveText('Reconnect attendance terminal');
    await expect(page.locator('#setupError')).toContainText('Generate a new setup key');
    await expect.poll(() => page.evaluate(async () => {
      const db = await new Promise((resolve, reject) => {
        const request = indexedDB.open('scholaraims-attendance-registry', 1);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
      });
      const value = await new Promise((resolve, reject) => {
        const request = db.transaction('config', 'readonly').objectStore('config').get('current');
        request.onsuccess = () => resolve(request.result || null);
        request.onerror = () => reject(request.error);
      });
      db.close();
      return value;
    })).toBeNull();
  });

  test('a five-minute server clock difference blocks timestamped scans', async ({ page }) => {
    const setupKey = 'J'.repeat(43);
    const deviceToken = 'K'.repeat(43);
    await page.route('**/attendance_kiosk_api.php', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
      const response = payload.action === 'roster' ? {
        success: true,
        date: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi' }).format(new Date()),
        roster_version: 'E2E_TEST_CLOCK',
        generated_at: new Date().toISOString(),
        students: []
      } : {
        success: true,
        institution_id: 950001,
        session_id: 950002,
        device_id: 950003,
        device_name: 'E2E_TEST Clock Gate',
        device_token: deviceToken,
        api_url: route.request().url(),
        app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
        time_zone: 'Asia/Karachi',
        server_time: new Date(Date.now() - 10 * 60 * 1000).toISOString()
      };
      await route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify(response) });
    });

    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await page.locator('#setupKey').fill(setupKey);
    await page.getByRole('button', { name: 'Connect device' }).click();
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#deviceState')).toHaveText('CLOCK NEEDS CORRECTION');
    await expect(page.locator('#networkStatus')).toContainText('Computer clock needs correction');
    await expect(page.locator('#cardInput')).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Submit' })).toBeDisabled();
  });

  test('reports when the browser denies persistent offline storage', async ({ page, context }) => {
    await page.route('http://offline-attendance.test/', route => route.fulfill({
      status: 200,
      contentType: 'text/html',
      body: '<!doctype html><html><body></body></html>'
    }));
    await page.goto('http://offline-attendance.test/');
    await page.evaluate(() => {
      Object.defineProperty(navigator, 'storage', {
        configurable: true,
        value: { persisted: async () => false, persist: async () => false, estimate: async () => ({ usage: 0, quota: 1000 }) }
      });
      window.kioskOfflineContext = {
        institutionId: 990001,
        sessionId: 990002,
        selectedDate: '2026-12-03',
        dynamicDate: false,
        timeZone: 'Asia/Karachi'
      };
    });
    await context.setOffline(true);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../student_management/assets/js/kiosk_offline.js') });
    const status = await page.evaluate(async () => {
      const published = new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('Storage health was not published.')), 2000);
        window.addEventListener('attendance-offline-status', event => {
          clearTimeout(timeout);
          resolve(event.detail);
        }, { once: true });
      });
      await window.SAOfflineAttendance.initialize();
      return published;
    });
    expect(status.storagePersistenceWarning).toBe(true);
  });

  test('the terminal fails closed when durable local storage is unavailable', async ({ page }) => {
    await page.addInitScript(() => {
      Object.defineProperty(window, 'indexedDB', { configurable: true, value: null });
    });
    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#scanner')).toBeHidden();
    await expect(page.locator('#setupRequired')).toBeVisible();
    await expect(page.locator('#setupRequired')).toContainText('Durable local storage is unavailable');
    await expect(page.locator('#deviceState')).toHaveText('STARTUP FAILED');
  });
});
