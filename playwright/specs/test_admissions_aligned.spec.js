// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const screenshotDir = path.join(__dirname, '..', 'test-results', 'screenshots');

test('Capture Admissions Aligned Dashboard', async ({ page }) => {
  fs.mkdirSync(screenshotDir, { recursive: true });
  await page.setViewportSize({ width: 1366, height: 768 });
  const creds = getTestCredentials();
  const auth = new AuthHelper(page);
  await auth.login(creds.admin.email, creds.admin.password);

  await page.goto('student_management/index.php?module=dashboard_home.php&view=admissions', { waitUntil: 'domcontentloaded' });
  await page.waitForSelector('.dashboard-banner', { timeout: 10000 });

  await page.screenshot({ path: path.join(screenshotDir, 'admissions_equal_1366x768.png'), fullPage: true });
});
