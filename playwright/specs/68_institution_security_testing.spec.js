// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();

test('68.01: licensed Super Admin can open tenant-scoped security testing controls', async ({ page }) => {
  test.skip(!credentials.admin.email || !credentials.admin.password, 'Admin test credentials not configured');
  await new AuthHelper(page).login(credentials.admin.email, credentials.admin.password);
  await page.goto('student_management/institution_profile.php', { waitUntil: 'domcontentloaded' });

  const tab = page.locator('[data-tab="tab-security-testing"]');
  await expect(tab).toBeVisible();
  await tab.click();
  await expect(page.locator('#ipFormSecurityTesting')).toBeVisible();
  await expect(page.locator('#verification_bypass_enabled')).toBeVisible();
  await expect(page.locator('#verification_bypass_duration')).toBeVisible();
  await expect(page.locator('#verification_bypass_reason')).toBeVisible();
});
