// @ts-check
const { test, expect } = require('@playwright/test');
const { execSync } = require('child_process');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Session Manager Modal', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    execSync(
      'C:\\xampp\\php\\php.exe -r "require \'connection/db_config.php\'; $conn->query(\\"DELETE FROM rate_limit_log WHERE action IN (\\\'session_delete_otp\\\', \\\'session_delete_otp_global\\\')\\");"',
      { cwd: 'c:\\xampp\\htdocs\\scholaraims' }
    );

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('students', { waitUntil: 'domcontentloaded' });
  });

  test('opens in switch mode without showing destructive delete controls', async ({ page }) => {
    await page.evaluate(() => window['openSessionModal']());

    await expect(page.locator('#sessMgrOverlay')).toHaveClass(/active/);
    await expect(page.locator('#sessMainActions')).toBeVisible();
    await expect(page.locator('#sessDeletePanel')).toBeHidden();
    await expect(page.locator('#sessOtpVerifyDiv')).toBeHidden();
  });

  test('shows deletion OTP flow only after an inactive session delete action', async ({ page }) => {
    await page.evaluate(() => window['openSessionModal']());
    await page.locator('.js-sess-toggle').click();

    const deleteAction = page.locator('.js-sess-delete-option').first();
    if (!(await deleteAction.isVisible().catch(() => false))) {
      test.skip(true, 'SKIPPED: No inactive session available for delete-flow verification');
      return;
    }

    await deleteAction.click();
    await expect(page.locator('#sessDeletePanel')).toBeVisible();
    await expect(page.locator('#sessOtpRequestDiv')).toBeVisible();

    await page.locator('.js-sess-send-otp').click();
    await expect(page.locator('#sessOtpVerifyDiv')).toBeVisible({ timeout: 10000 });
    await expect(page.getByText('Could not send OTP')).toHaveCount(0);
  });
});
