// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

test.describe('Email Center', () => {
  const credentials = getTestCredentials();

  test.beforeEach(async ({ page }) => {
    if (!credentials.admin.email || !credentials.admin.password) {
      test.skip(true, 'SKIPPED: Admin test credentials not configured');
      return;
    }

    const auth = new AuthHelper(page);
    await auth.login(credentials.admin.email, credentials.admin.password);
    await page.goto('student_management/email_center.php', { waitUntil: 'domcontentloaded' });
  });

  test('renders logs, queue, and templates tabs', async ({ page }) => {
    await expect(page.locator('.email-center')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Email Center' })).toBeVisible();
    await expect(page.locator('#ecTabLogs')).toHaveClass(/active/);

    await page.getByRole('button', { name: 'Queue', exact: true }).click();
    await expect(page.locator('#ecTabQueue')).toHaveClass(/active/);

    await page.getByRole('button', { name: 'Templates' }).click();
    await expect(page.locator('#ecTabTemplates')).toHaveClass(/active/);
  });

  test('pretty URL loads Email Center content through the SPA', async ({ page }) => {
    await page.goto('email-center', { waitUntil: 'domcontentloaded' });

    await expect(page.locator('.email-center')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Email Center' })).toBeVisible();
    await expect(page.getByText('Unknown email center action.')).toHaveCount(0);
  });
});
