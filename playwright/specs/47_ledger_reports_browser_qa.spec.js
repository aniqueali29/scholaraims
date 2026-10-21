// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

test.describe('Student Ledger audit bridge and Accounting Daybook', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected: ${dialog.message()}`);
    });
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
  });

  test('47.01: dedicated Student Ledger route renders its audit views', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/student-ledger', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'student-ledger', { timeout: 15000 });
    const ledger = page.locator('#tab-ledger');
    await expect(ledger).toBeVisible();
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveText('Fee Audit & Receivable Aging');
    await expect(ledger).toContainText('Accounting Domain Separation Notice');
    await expect(page.locator('#ledgerSubTabs .ledger-subtab-btn')).toHaveCount(2);
    await expect(page.locator('#subtab-fee-recon')).toBeVisible();
    await expect(page.locator('#feeReconTable')).toBeVisible();

    const views = [
      ['#subtab-aging-btn', '#subtab-aging', '#receivableAgingTable'],
      ['#subtab-fee-recon-btn', '#subtab-fee-recon', '#feeReconTable'],
    ];
    for (const [button, pane, table] of views) {
      await page.locator(button).click();
      await expect(page.locator(pane)).toBeVisible();
      await expect(page.locator(table)).toBeVisible();
    }
    errors.assertNoErrors();
  });

  test('47.02: Student Ledger remains contained on mobile', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 375, height: 667 });
    await page.goto('fee-reports/student-ledger', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-ledger')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#feeReconTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    errors.assertNoErrors();
  });

  test('47.03: Ledger export opens the requested document preview', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/student-ledger', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#tab-ledger')).toBeVisible({ timeout: 15000 });
    await page.locator('#tab-ledger .dropdown-toggle:has-text("Export Audit")').click();
    const csvOption = page.locator('button[data-ledger-export="fee_reconciliation"][data-doc-type="csv"]');
    await expect(csvOption).toBeVisible();

    const requestPromise = page.context().waitForEvent('request', {
      predicate: request => request.url().includes('/preview') && request.method() === 'POST'
    });
    await csvOption.click();
    const request = await requestPromise;
    expect(request.postData() || '').toContain('source=fee_reconciliation');
    expect(request.postData() || '').toContain('doc_type=csv');
    for (const candidate of page.context().pages()) {
      if (candidate !== page) await candidate.close();
    }
    errors.assertNoErrors();
  });

  test('47.04: Accounting Daybook owns authoritative financial reports and exports', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('daybook?tab=reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#pane-reports')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#pane-reports h5').first()).toContainText('Authoritative Financial Accounting Reports');
    await expect(page.locator('#accountingReportForm')).toBeVisible();
    await expect(page.locator('#subtab-ar-tb')).toBeVisible();

    await page.locator('#pane-reports .dropdown-toggle').click();
    const cashCsvOption = page.locator('#pane-reports button[data-ledger-export="cash_book"][data-doc-type="csv"]');
    await expect(cashCsvOption).toBeVisible();
    const [previewPage] = await Promise.all([
      page.context().waitForEvent('page'),
      cashCsvOption.click()
    ]);
    await previewPage.waitForLoadState('domcontentloaded');
    await expect(previewPage.locator('.preview-title')).toContainText('Cash Book Report');
    await previewPage.close();
    errors.assertNoErrors();
  });
});
