// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Institution Profile Secret Toggles', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('institution-profile?tab=tab-smtp', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-smtp')).toHaveClass(/active/);
  });

  test('SMTP password eye toggles visibility', async ({ page }) => {
    await expect(page.locator('#mail_pass')).toHaveAttribute('type', 'password');

    await page.locator('#toggleSmtpPass').click();
    await expect(page.locator('#mail_pass')).toHaveAttribute('type', 'text');

    await page.locator('#toggleSmtpPass').click();
    await expect(page.locator('#mail_pass')).toHaveAttribute('type', 'password');
  });

  test('SMTP test panel stays usable on mobile width', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload({ waitUntil: 'domcontentloaded' });

    await expect(page.locator('.iph-smtp-test-panel')).toBeVisible();
    await expect(page.locator('#smtpTestEmail')).toBeVisible();
    await expect(page.locator('#smtpTestBtn')).toBeVisible();

    const hasHorizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    expect(hasHorizontalOverflow).toBe(false);
  });
});
