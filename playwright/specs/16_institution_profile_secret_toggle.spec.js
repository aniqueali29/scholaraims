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
    await page.locator('[data-bs-target="#emailSetupModal"]').click();
    await expect(page.locator('#emailSetupModal')).toBeVisible();
    await expect(page.locator('#smtp_password_replacement')).toHaveAttribute('type', 'password');

    await page.locator('#toggleSmtpPass').click();
    await expect(page.locator('#smtp_password_replacement')).toHaveAttribute('type', 'text');

    await page.locator('#toggleSmtpPass').click();
    await expect(page.locator('#smtp_password_replacement')).toHaveAttribute('type', 'password');
  });

  test('SMTP diagnostic is available from the Email section', async ({ page }) => {
    await page.locator('[data-bs-target="#smtpTestModal"]').click();
    await expect(page.locator('#smtpTestModal')).toBeVisible();
    await expect(page.locator('#smtpProfileTestEmail')).toBeVisible();
    await expect(page.locator('#smtpProfileTestBtn')).toBeVisible();
  });

  test('email setup and templates stay usable on mobile width', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload({ waitUntil: 'domcontentloaded' });

    await expect(page.locator('#tab-smtp [aria-label="Email setup summary"]')).toBeVisible();
    await expect(page.locator('#tab-smtp .iph-template-table tbody tr').first()).toBeVisible();
    await page.locator('#tab-smtp .iph-template-table .iph-icon-action').first().click();
    await expect(page.locator('.iph-template-editor').first()).toBeVisible();

    const hasHorizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    expect(hasHorizontalOverflow).toBe(false);
  });

  test('messaging credentials and templates use protected modals', async ({ page }) => {
    await page.locator('.iph-tab-btn[data-tab="tab-sms"]').click();
    await expect(page.locator('#tab-sms')).toHaveClass(/active/);
    await expect(page.locator('#tab-sms .iph-email-summary')).toBeVisible();

    await page.locator('[data-bs-target="#messagingSetupModal"]').click();
    await expect(page.locator('#messagingSetupModal')).toBeVisible();
    await expect(page.locator('#twilio_token')).toHaveValue('');
    await page.locator('#messagingSetupModal [data-bs-dismiss="modal"]').first().click();

    await page.locator('#tab-sms .iph-template-table .iph-icon-action').first().click();
    await expect(page.locator('#tab-sms .iph-sms-template-editor').first()).toBeVisible();
  });

  test('messaging management stays usable on mobile width', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.locator('.iph-tab-btn[data-tab="tab-sms"]').click();
    await expect(page.locator('#tab-sms .iph-template-table tbody tr').first()).toBeVisible();
    await page.locator('[data-bs-target="#messagingTestModal"]').click();
    await expect(page.locator('#messagingTestModal')).toBeVisible();
    await expect(page.locator('#smsProfileTestPhone')).toBeVisible();

    const hasHorizontalOverflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    expect(hasHorizontalOverflow).toBe(false);
  });
});
