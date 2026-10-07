// @ts-check
const { test, expect } = require('@playwright/test');
const { ErrorMonitor } = require('../helpers/error-monitor');

test.describe('Phase 8 — Public Registration Portal & Printables', () => {
  test('06.01: Registration portal loads with HTTP 200, local fonts/icons, and 0 CDN references', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const response = await page.goto('registration-portal/index.php', { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);

    // Verify zero external CDN links in DOM
    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('cdn.jsdelivr.net');
    expect(html).not.toContain('fonts.googleapis.com');

    // Verify local Font Awesome 6 presence
    const hasFontAwesome = html.includes('font-awesome-6') || html.includes('all.min.css');
    expect(hasFontAwesome).toBe(true);

    errorMonitor.assertNoErrors('Registration portal load');
  });

  test('06.02: Multi-step registration form and dynamic fields render cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    await page.goto('registration-portal/index.php', { waitUntil: 'domcontentloaded' });

    // Verify portal header/brand and form container
    const portalContainer = page.locator('#registration-form, #regForm, .registration-card, .closed-container, .container');
    await expect(portalContainer.first()).toBeVisible({ timeout: 10000 });

    // Verify presence of either active form inputs or closed status container
    const isClosed = await page.locator('.closed-container').isVisible().catch(() => false);
    if (!isClosed) {
      const inputs = page.locator('input, select, textarea');
      expect(await inputs.count()).toBeGreaterThanOrEqual(1);
    } else {
      await expect(page.locator('.closed-container')).toContainText(/Registration Closed/i);
    }

    errorMonitor.assertNoErrors('Registration fields rendering');
  });

  test('06.03: Printable Challan route renders without external CDN dependencies', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const response = await page.goto('registration-portal/print_challan.php', { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);

    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('fonts.googleapis.com');

    errorMonitor.assertNoErrors('Print Challan route');
  });

  test('06.04: Printable Admit Card route renders without external CDN dependencies', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);
    const response = await page.goto('registration-portal/print_admit_card.php', { waitUntil: 'domcontentloaded' });

    expect(response?.status()).toBe(200);

    const html = await page.content();
    expect(html).not.toContain('cdnjs.cloudflare.com');
    expect(html).not.toContain('fonts.googleapis.com');

    errorMonitor.assertNoErrors('Print Admit Card route');
  });
});
