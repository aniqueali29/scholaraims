// @ts-check
const { test, expect } = require('@playwright/test');
const fs = require('fs');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const screenshotDir = path.join(__dirname, '..', 'test-results', 'screenshots');

test('Capture Finance & Admissions Aligned Dashboards', async ({ page }) => {
  fs.mkdirSync(screenshotDir, { recursive: true });
  await page.setViewportSize({ width: 1366, height: 768 });
  const creds = getTestCredentials();
  const auth = new AuthHelper(page);
  await auth.login(creds.admin.email, creds.admin.password);

  // Finance view
  await page.goto('student_management/index.php?module=dashboard_home.php&view=finance', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.finance-dashboard-unified')).toBeVisible({ timeout: 10000 });
  await page.screenshot({ path: path.join(screenshotDir, 'finance_equal_1366x768.png'), fullPage: true });

  // Admissions view
  await page.goto('student_management/index.php?module=dashboard_home.php&view=admissions', { waitUntil: 'domcontentloaded' });
  await expect(page.locator('#admissions-kpi-grid')).toBeVisible({ timeout: 10000 });
  await page.screenshot({ path: path.join(screenshotDir, 'admissions_equal_1366x768.png'), fullPage: true });
});
