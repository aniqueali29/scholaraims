// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const prefix = `E2E_TEST_ATT_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_attendance_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.admin.email, prefix], { encoding: 'utf8' }).trim());
}

test.describe('Phase 4.4 Track 4.4.1 — Attendance Engines & Verification', () => {
  test.beforeAll(() => {
    if (!credentials.admin?.email || !credentials.admin?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test('33.01: Subject attendance register loads filter controls, mode switch tabs, and summary sidebar without errors', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    expect(fixture?.studentId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Open subject attendance register via app shell with class filter
    await page.goto(`student_management/index.php?module=attendance.php&class=${encodeURIComponent(fixture.className)}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.attendance-page-wrap')).toBeVisible({ timeout: 15000 });

    // Verify tabs bar
    const tabsBar = page.locator('#attendanceTabs');
    await expect(tabsBar).toBeVisible();
    await expect(page.locator('#manual-tab')).toBeVisible();
    await expect(page.locator('#individual-tab')).toBeVisible();
    await expect(page.locator('#qr-tab')).toBeVisible();

    // Verify manual mode content area
    await expect(page.locator('#manual-mode')).toBeVisible();

    // Verify date navigation and filter bar in header
    await expect(page.locator('.attendance-page-wrap select[name="class"]').or(page.locator('#classSelect')).or(page.locator('select').first())).toBeVisible();

    errorMonitor.assertNoErrors('33.01 Subject Attendance Register');
  });

  test('33.02: Daily kiosk and scanner dashboard loads viewfinder, card input, and live KPI stats chips', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    expect(fixture?.studentId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Open global kiosk attendance via app shell
    await page.goto('student_management/index.php?module=global_attendance.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.kiosk-page-wrap')).toBeVisible({ timeout: 15000 });

    // Verify scanner card and input element
    const scannerWrapper = page.locator('#scannerWrapper');
    await expect(scannerWrapper).toBeVisible();

    const qrInput = page.locator('#qrInput');
    await expect(qrInput).toBeAttached();

    // Verify KPI stats dashboard cards
    const statsRow = page.locator('#statsRow');
    await expect(statsRow).toBeVisible();
    await expect(page.locator('#stat-total')).toBeVisible();

    errorMonitor.assertNoErrors('33.02 Daily Kiosk Scanner Dashboard');
  });

  test('33.03: Daily kiosk keeps a card scan in durable storage while the network is offline', async ({ page, context }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    expect(fixture?.rollNo).toBeTruthy();

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/index.php?module=global_attendance.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#scannerWrapper #offlineAttendanceStatus')).toHaveCount(0);
    await page.locator('[data-bs-target="#settingsModal"]').click();
    await page.locator('#cg-tab-hardware-btn').click();
    await expect(page.locator('#offlineAttendanceStatus')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#offlineAttendanceStatus')).toContainText('Online', { timeout: 15000 });
    await expect(page.locator('#offlineDeviceName')).toBeVisible();
    await page.evaluate(() => {
      document.getElementById('offlineAttendanceApp')?.addEventListener('click', event => event.preventDefault(), { once: true });
      window.dispatchEvent(new CustomEvent('attendance-offline-status', { detail: { online: true, pending: 0, failed: 1 } }));
    });
    await expect(page.locator('#offlineAttendanceStatus')).toContainText('1 need review');
    await page.locator('#offlineAttendanceStatus').click();
    await expect(page.locator('#offlineAttendanceApp')).toHaveAttribute('href', /#needs-review$/);
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('attendance-offline-status', { detail: { online: true, pending: 0, failed: 0 } })));
    await page.locator('#settingsModal .cg-absolute-close').click();
    await expect(page.locator('#settingsModal')).not.toBeVisible();

    await context.setOffline(true);
    const input = page.locator('#qrInput');
    await input.fill(fixture.rollNo);
    await input.press('Enter');

    await expect(page.locator('#scanResultMsg')).toContainText('Saved safely on this device', { timeout: 10000 });
    await page.locator('[data-bs-target="#settingsModal"]').click();
    await page.locator('#cg-tab-hardware-btn').click();
    await expect(page.locator('#offlineAttendanceStatus')).toContainText('Offline • 1 saved', { timeout: 10000 });
    const queued = await page.evaluate(async () => {
      const contextData = window.kioskOfflineContext;
      const dbName = `scholaraims-attendance-${Number(contextData.institutionId)}-${Number(contextData.sessionId)}`;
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
  });

  test('33.04: Smart QR attendance tab switches cleanly and exposes session controls', async ({ page }) => {
    test.skip(!credentials.admin?.email || !credentials.admin?.password, 'Admin test credentials not configured');
    expect(fixture?.studentId).toBeGreaterThan(0);

    const errorMonitor = new ErrorMonitor(page);
    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    await page.goto('student_management/index.php?module=attendance.php', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.attendance-page-wrap')).toBeVisible({ timeout: 15000 });

    // Click on Smart QR Mode tab
    const qrTab = page.locator('#qr-tab');
    await qrTab.click();

    // Verify QR mode pane becomes active
    const qrPane = page.locator('#qr-mode');
    await expect(qrPane).toBeVisible({ timeout: 5000 });

    // Verify QR setup configuration inputs
    const qrSetup = page.locator('#qrSetup');
    await expect(qrSetup).toBeVisible();

    const startBtn = qrSetup.locator('button[data-attendance-action="start-qr"]');
    await expect(startBtn).toBeVisible();

    errorMonitor.assertNoErrors('33.03 Smart QR Attendance Tab');
  });
});
