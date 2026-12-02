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
        const open = indexedDB.open('scholaraims-attendance-910001-910002', 1);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
          const count = open.result.transaction('scans', 'readonly').objectStore('scans').count();
          count.onerror = () => reject(count.error);
          count.onsuccess = () => resolve(count.result);
        };
      });
    })).toBe(1);
  });

  test('a new PC can pair from the standalone app with only a device setup key', async ({ page }) => {
    const deviceToken = 'B'.repeat(43);
    let bootstrapRequests = 0;
    await page.route('**/attendance_kiosk_api.php', async route => {
      expect(route.request().headers().authorization).toBe(`Bearer ${deviceToken}`);
      const action = JSON.parse(route.request().postData() || '{}').action;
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
          api_url: route.request().url(),
          app_url: new URL('student_management/offline-attendance/', test.info().project.use.baseURL).href,
          time_zone: 'Asia/Karachi'
        })
      });
    });
    await page.goto('student_management/offline-attendance/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#setupRequired')).toBeVisible();
    await page.locator('#setupKey').fill(deviceToken);
    await page.getByRole('button', { name: 'Connect device' }).click();
    await expect(page.locator('#scanner')).toBeVisible({ timeout: 10000 });
    await expect(page.locator('#deviceName')).toContainText('E2E_TEST Newly Paired Gate');
    expect(bootstrapRequests).toBeGreaterThan(0);
  });

  test('a rejected scan shows its server reason and can be dismissed after review', async ({ page }) => {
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

    await expect(page.locator('#failedScans')).toBeVisible();
    await expect(page.locator('#failedScanList')).toContainText(rejection);
    await page.getByRole('button', { name: 'Dismiss' }).click();
    await expect(page.locator('#failedScans')).toBeHidden();
  });
});
