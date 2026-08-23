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
    await page.goto('student_management/institution_profile.php#tab-smtp', { waitUntil: 'domcontentloaded' });
  });

  test('SMTP password eye toggles visibility', async ({ page }) => {
    await expect(page.locator('#mail_pass')).toHaveAttribute('type', 'password');

    await page.locator('#toggleSmtpPass').click();
    await expect(page.locator('#mail_pass')).toHaveAttribute('type', 'text');

    await page.locator('#toggleSmtpPass').click();
    await expect(page.locator('#mail_pass')).toHaveAttribute('type', 'password');
  });
});
