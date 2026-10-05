// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

test.describe('Retired Bank Reconciliation report', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected: ${dialog.message()}`);
    });
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
    await page.goto('fee-reports/reconciliation', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'reconciliation', { timeout: 15000 });
  });

  test('45.01: dedicated route explains retirement and preserves historical data visibility', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    const report = page.locator('#tab-reconciliation');
    await expect(report).toBeVisible();
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveText('Fee-to-Voucher Reconciliation');
    await expect(report.locator('h5')).toContainText('Retired / Historical Reference');
    await expect(report).toContainText('Automated Statement Scroll Reconciliation Retired');
    await expect(report.locator('.fee-recon-stat-box')).toHaveCount(3);
    await expect(report.locator('#bankScrollTable')).toBeVisible();
    await expect(page.locator('[data-module="fee_reports.php?report=reconciliation"]')).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  test('45.02: replacement workflow links open the current reports', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    const report = page.locator('#tab-reconciliation');
    const ledgerLink = report.locator('[data-module="fee_reports.php?report=student-ledger"]').first();
    await expect(ledgerLink).toBeVisible();
    await ledgerLink.click();
    await expect(page).toHaveURL(/fee-reports\/student-ledger/);
    await expect(page.locator('#tab-ledger')).toBeVisible({ timeout: 15000 });

    await page.goto('fee-reports/reconciliation', { waitUntil: 'domcontentloaded' });
    const cashLink = page.locator('#tab-reconciliation [data-module="fee_reports.php?report=daily-cash"]').first();
    await cashLink.click();
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 15000 });
    errors.assertNoErrors();
  });

  test('45.03: mobile report is contained and summary cards stack', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#tab-reconciliation .fee-recon-stat-box')).toHaveCount(3);
    await expect(page.locator('#bankScrollTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    errors.assertNoErrors();
  });
});
