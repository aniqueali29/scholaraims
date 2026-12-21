// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

test.describe('Bank reconciliation and fee ledger routing', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected: ${dialog.message()}`);
    });
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
    await page.goto('bank-reconciliation', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#bankReconciliationPageContent')).toBeVisible({ timeout: 15000 });
  });

  test('45.01: active bank workspace exposes batches and review totals', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveText('Bank Reconciliation');
    await expect(page.locator('#bankScrollBatchesTable')).toBeVisible();
    await expect(page.locator('#btnRefreshScrollBatches')).toBeVisible();
    for (const id of ['Batches','TotalRows','Posted','Exceptions']) {
      await expect(page.locator('#scrollStat'+id)).toBeVisible();
    }
    await expect(page.locator('#submenu-finance [data-module="bank_reconciliation.php"]')).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  test('45.02: legacy fee report opens the fee-to-voucher ledger and links to daily cash', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/reconciliation', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report','student-ledger');
    await expect(page.locator('#tab-ledger #feeReconTable')).toBeVisible();
    await page.locator('#submenu-fee-reports [data-module="fee_reports.php?report=daily-cash"]').click();
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 15000 });
    errors.assertNoErrors();
  });

  test('45.03: mobile bank workspace keeps the batch table within the page', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#bankScrollBatchesTable')).toBeVisible();
    await expect(page.locator('#scrollStatExceptions')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    errors.assertNoErrors();
  });
});
