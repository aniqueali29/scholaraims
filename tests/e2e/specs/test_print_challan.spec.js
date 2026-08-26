// @ts-check
const { test, expect } = require('@playwright/test');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const screenshotDir = path.join(__dirname, '..', 'test-results', 'screenshots');

test('Verify Print Challan GET request works with token', async ({ page }) => {
  fs.mkdirSync(screenshotDir, { recursive: true });
  await page.setViewportSize({ width: 1366, height: 768 });
  const creds = getTestCredentials();
  const auth = new AuthHelper(page);
  await auth.login(creds.admin.email, creds.admin.password);

  const token = crypto.createHash('sha256').update('e2e-fin-paid').digest('hex');
  const res = await page.goto(`student_management/print_challan.php?token=${token}`, { waitUntil: 'domcontentloaded' });
  expect(res?.status()).toBe(200);

  await expect(page.locator('.voucher-column').first()).toBeVisible({ timeout: 10000 });
  await expect(page.locator('text=E2E_TEST_Finance_Paid').first()).toBeVisible();
  await page.screenshot({ path: path.join(screenshotDir, 'print_challan_test.png'), fullPage: true });
});
