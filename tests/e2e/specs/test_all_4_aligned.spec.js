// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const screenshotDir = path.join(__dirname, '..', 'test-results', 'screenshots');

test('Capture All 4 Aligned Dashboards', async ({ page }) => {
  fs.mkdirSync(screenshotDir, { recursive: true });
  await page.setViewportSize({ width: 1366, height: 768 });
  const creds = getTestCredentials();
  const auth = new AuthHelper(page);
  await auth.login(creds.admin.email, creds.admin.password);

  const views = ['institution_admin', 'faculty', 'finance', 'admissions'];
  for (const v of views) {
    await page.goto(`student_management/index.php?module=dashboard_home.php&view=${v}`, { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('.welcome-banner', { timeout: 10000 });
    await page.screenshot({ path: path.join(screenshotDir, `final_${v}_1366x768.png`), fullPage: true });
  }
});
