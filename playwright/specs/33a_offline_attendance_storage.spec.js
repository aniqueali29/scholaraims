// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');

test.describe('Offline attendance browser storage', () => {
  test('queues a scan in IndexedDB and removes it after a successful reconnect sync', async ({ page, context }) => {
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
          const count = open.result.transaction('scans', 'readonly').objectStore('scans').count();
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
          const count = open.result.transaction('scans', 'readonly').objectStore('scans').count();
          count.onerror = () => reject(count.error);
          count.onsuccess = () => resolve(count.result);
        };
      });
    })).toBe(0);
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

  test('standalone kiosk shell cold-starts after the network is disconnected', async ({ page, context }) => {
    await page.route('**/attendance_kiosk_api.php', async route => {
      const payload = JSON.parse(route.request().postData() || '{}');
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
          api_url: route.request().url(),
          app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
          time_zone: 'Asia/Karachi'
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
      deviceToken: 'A'.repeat(43),
      apiUrl: new URL('student_management/attendance_kiosk_api.php', test.info().project.use.baseURL).href,
      appUrl: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
      timeZone: 'Asia/Karachi',
      selectedDate
    });
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#scanner')).toBeVisible();
    await expect(page.locator('#deviceName')).toContainText('E2E_TEST Offline Gate');
    await page.evaluate(() => navigator.serviceWorker.ready);

    await context.setOffline(true);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await page.locator('#cardInput').fill('E2E_TEST_COLD_START_001');
    await page.locator('#cardInput').press('Enter');
    await expect.poll(() => page.evaluate(async () => {
      return new Promise((resolve, reject) => {
        const open = indexedDB.open('scholaraims-attendance-910001-device-910003', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const count = open.result.transaction('scans', 'readonly').objectStore('scans').count();
          count.onerror = () => reject(count.error);
          count.onsuccess = () => resolve(count.result);
        };
      });
    })).toBe(1);
    const backgroundSync = await page.evaluate(async () => {
      const registration = await navigator.serviceWorker.ready;
      return { supported: Boolean(registration.sync), tags: registration.sync ? await registration.sync.getTags() : [] };
    });
    expect(backgroundSync.supported).toBe(true);
    expect(backgroundSync.tags).toContain('scholaraims-attendance-sync');
  });

  test('a new PC can pair from the standalone app with only a device setup key', async ({ page }) => {
    const setupKey = 'B'.repeat(43);
    const deviceToken = 'F'.repeat(43);
    let bootstrapRequests = 0;
    await page.route('**/attendance_kiosk_api.php', async route => {
      const action = JSON.parse(route.request().postData() || '{}').action;
      const expectedToken = action === 'bootstrap' && bootstrapRequests === 0 ? setupKey : deviceToken;
      expect(route.request().headers().authorization).toBe(`Bearer ${expectedToken}`);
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
          device_token: deviceToken,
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
  });

  test('a rejected scan shows its reason and can be retried after correction', async ({ page }) => {
    const deviceToken = 'C'.repeat(43);
    const rollNo = 'E2E_TEST_REJECTED_001';
    const rejection = 'Attendance is outside the configured check-in and check-out windows.';
    let syncAttempts = 0;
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
          success: syncAttempts++ > 0,
          event_id: payload.events[0].event_id,
          message: syncAttempts > 1 ? 'Attendance synchronized after correction.' : rejection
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

    await expect(page.locator('#failedScans')).toBeVisible();
    await expect(page.locator('#failedScanList')).toContainText(rejection);
    await page.getByRole('button', { name: 'Retry after correction' }).click();
    await expect(page.locator('#failedScans')).toBeHidden();
    expect(syncAttempts).toBe(2);
  });
});
