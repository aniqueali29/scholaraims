// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Phase 10 — Two-Factor Authentication (2FA) UI & Local QR Rendering', () => {
  const credentials = getTestCredentials();

  test('08.01: 2FA setup page renders local QR canvas with 0 external API requests and strict CSP', async ({ page }) => {
    if (!credentials.staff.email || !credentials.staff.password) {
      test.skip(true, 'SKIPPED: Staff test credentials not configured');
      return;
    }

    // Monitor network to ensure zero external calls to api.qrserver.com or google charts
    let externalQrRequested = false;
    page.on('request', (request) => {
      const url = request.url();
      if (url.includes('api.qrserver.com') || url.includes('chart.googleapis.com')) {
        externalQrRequested = true;
      }
    });

    const auth = new AuthHelper(page);
    const errorMonitor = new ErrorMonitor(page);
    await auth.login(credentials.staff.email, credentials.staff.password);

    // Navigate to 2FA Setup page
    const response = await page.goto('auth/setup_2fa.php', { waitUntil: 'domcontentloaded' });
    expect(response?.status()).toBe(200);
    await expect(page).toHaveURL(/setup_2fa\.php/, { timeout: 10000 });

    // Verify QR container exists
    const qrContainer = page.locator('#qrcode');
    await expect(qrContainer).toBeVisible({ timeout: 10000 });

    // Verify local QR library has rendered canvas or image inside #qrcode
    const qrRendered = await page.evaluate(() => {
      const qrEl = document.getElementById('qrcode');
      return qrEl ? (qrEl.querySelector('canvas, img') !== null || qrEl.innerHTML.length > 20) : false;
    });
    expect(qrRendered).toBe(true);

    // Verify zero external QR requests
    expect(externalQrRequested).toBe(false);

    // Verify zero console errors or CSP violations
    await auth.assertNoPhpErrors();
    errorMonitor.assertNoErrors('2FA Local QR Rendering');
  });
});
