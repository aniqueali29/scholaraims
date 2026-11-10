const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

async function openSecurityCenter(page) {
  await page.goto('student_management/index.php?module=security_center.php', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('[data-security-center]')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Security Center' })).toBeVisible();
}

test.describe('Security Center', () => {
  test('registers two browser sessions, revokes the other session, and remains responsive', async ({ page, browser }) => {
    test.setTimeout(90000);
    const credentials = getTestCredentials().admin;
    test.skip(!credentials.email || !credentials.password, 'E2E Super Admin credentials are not configured.');

    const auth = new AuthHelper(page);
    await auth.login(credentials.email, credentials.password);

    const otherContext = await browser.newContext({
      viewport: { width: 1280, height: 720 },
      baseURL: (process.env.E2E_BASE_URL || 'http://localhost/scholaraims').replace(/\/?$/, '/'),
      userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:123.0) Gecko/20100101 Firefox/123.0',
      extraHTTPHeaders: process.env.E2E_HOST_HEADER ? { Host: process.env.E2E_HOST_HEADER } : undefined,
    });
    const otherPage = await otherContext.newPage();
    try {
      await new AuthHelper(otherPage).login(credentials.email, credentials.password);
      await openSecurityCenter(page);

      const rows = page.locator('[data-session-table] tbody tr[data-search]');
      const otherSessionRow = rows
        .filter({ hasText: 'Firefox on Windows (Desktop)' })
        .filter({ has: page.locator('.security-status--active') });
      await expect(otherSessionRow).toHaveCount(1);
      await expect(otherSessionRow.locator('.security-status--active')).toHaveCount(1);
      await expect(otherSessionRow.locator('[data-revoke-session]')).toHaveCount(1);
      const otherSessionId = await otherSessionRow.getAttribute('data-session-id');
      expect(otherSessionId).toMatch(/^\d+$/);
      await expect(page.getByRole('tab', { name: /Active Sessions/i })).toHaveAttribute('aria-selected', 'true');

      await page.getByRole('tab', { name: /Security Alerts/i }).click();
      await expect(page.getByRole('tab', { name: /Security Alerts/i })).toHaveAttribute('aria-selected', 'true');
      await expect(page.locator('[data-security-panel="alerts"]')).toHaveClass(/active/);
      await page.getByRole('tab', { name: /Active Sessions/i }).click();

      for (const viewport of [
        { width: 1280, height: 720 },
        { width: 900, height: 900 },
        { width: 390, height: 844 },
      ]) {
        await page.setViewportSize(viewport);
        await expect(page.locator('[data-security-center]')).toBeVisible();
        const bodyOverflows = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
        expect(bodyOverflows).toBe(false);
      }

      await page.setViewportSize({ width: 1280, height: 720 });
      await otherSessionRow.locator('[data-revoke-session]').click();
      await expect(page.locator('#smartConfirmModal')).toHaveClass(/is-open/);
      await page.locator('#smartConfirmBtn').click();
      await expect(page.locator(`[data-session-id="${otherSessionId}"] .security-status--revoked`)).toHaveCount(1);

      await otherPage.reload({ waitUntil: 'domcontentloaded' });
      await expect(otherPage).toHaveURL(/\/(?:auth\/login\.php|login)(?:\?|$)/);
      await auth.assertNoPhpErrors();
    } finally {
      await otherContext.close();
    }
  });
});
