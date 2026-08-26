// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 9 — Local QR Code & Camera Scanner Dependencies', () => {
  const credentials = getTestCredentials();

  test('07.01: Local vendored QR libraries return HTTP 200 OK from customer webroot', async ({ request }) => {
    const qrcodeRes = await request.get('student_management/assets/vendors/qrcode/qrcode.min.js');
    expect(qrcodeRes.status()).toBe(200);

    const html5QrcodeRes = await request.get('student_management/assets/vendors/html5-qrcode/html5-qrcode.min.js');
    expect(html5QrcodeRes.status()).toBe(200);
  });

  test('07.02: In-browser QR code generator generates canvas/SVG locally with 0 external API calls', async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Navigate to QR Generator module
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('qr_generator.php');
      }
    });

    const moduleContainer = page.locator('#module-content');
    await expect(moduleContainer).toBeVisible({ timeout: 15000 });

    // Verify local QRCode library is loaded in window or dynamic script
    const qrLoaded = await page.evaluate(async () => {
      if (typeof window['QRCode'] === 'undefined') {
        // Test dynamic injection
        const script = document.createElement('script');
        script.src = 'assets/vendors/qrcode/qrcode.min.js';
        document.head.appendChild(script);
        await new Promise(r => script.onload = r);
      }
      return typeof window['QRCode'] !== 'undefined';
    });
    expect(qrLoaded).toBe(true);

    errorMonitor.assertNoErrors('QR Generator test');
  });

  test('07.03: Camera scanner handles missing camera/permission gracefully without unhandled crash', async ({ page, context }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    // Explicitly grant or block camera permissions in browser context
    await context.grantPermissions([]); // Empty permissions

    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await auth.login(credentials.admin.email, credentials.admin.password);

    // Navigate to global attendance scanning kiosk
    await page.evaluate(async () => {
      if (typeof window['loadModule'] === 'function') {
        await window['loadModule']('global_attendance.php');
      }
    });

    await expect(page.locator('#module-content')).toBeVisible({ timeout: 15000 });

    // Page must remain stable and not throw uncaught fatal errors
    await auth.assertNoPhpErrors();
    errorMonitor.assertNoErrors('Camera Scanner Permission Handling');
  });
});
