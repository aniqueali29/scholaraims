// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

test.describe('Phase 5 — General Ledger & Daybook Analytics Browser QA Suite', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
  });

  test('47.01: General Ledger tab renders sub-tabs, double-entry badge, and switches sub-panes', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Verify all 5 main tabs are present
    await expect(page.locator('#tab-collections-btn')).toBeVisible();
    await expect(page.locator('#tab-defaulters-btn')).toBeVisible();
    await expect(page.locator('#tab-reconciliation-btn')).toBeVisible();
    await expect(page.locator('#tab-fee-heads-btn')).toBeVisible();
    const ledgerTabBtn = page.locator('#tab-ledger-btn');
    await expect(ledgerTabBtn).toBeVisible();
    await expect(ledgerTabBtn).toContainText('General Ledger & Daybook');

    // Click General Ledger tab
    await ledgerTabBtn.click();
    await expect(ledgerTabBtn).toHaveClass(/active/);
    const ledgerPane = page.locator('#tab-ledger');
    await expect(ledgerPane).toBeVisible();

    // Verify the fee-domain boundary and audit-first default
    await expect(ledgerPane.locator('h5').first()).toContainText('General Ledger & Daybook Analytics');
    await expect(ledgerPane).toContainText('Audit bridge linking student fee payments');
    await expect(ledgerPane).toContainText('Accounting Domain Separation Notice');
    await expect(ledgerPane.locator('.badge').first()).toBeVisible();

    // Verify all 6 subtabs exist
    await expect(page.locator('#subtab-trial-balance-btn')).toBeVisible();
    await expect(page.locator('#subtab-cash-book-btn')).toBeVisible();
    await expect(page.locator('#subtab-bank-book-btn')).toBeVisible();
    await expect(page.locator('#subtab-voucher-summary-btn')).toBeVisible();
    await expect(page.locator('#subtab-fee-recon-btn')).toBeVisible();
    await expect(page.locator('#subtab-aging-btn')).toBeVisible();

    // Default subtab: Fee-to-Voucher Audit active
    await expect(page.locator('#subtab-fee-recon')).toBeVisible();
    await expect(page.locator('#feeReconTable')).toBeVisible();

    // Switch to the compatibility Trial Balance mirror
    await page.locator('#subtab-trial-balance-btn').click();
    await expect(page.locator('#subtab-trial-balance')).toBeVisible();
    await expect(page.locator('#trialBalanceTable')).toBeVisible();

    // Switch to Cash Book subtab
    await page.locator('#subtab-cash-book-btn').click();
    await expect(page.locator('#subtab-cash-book')).toBeVisible();
    await expect(page.locator('#cashBookTable')).toBeVisible();

    // Switch to Bank Book subtab
    await page.locator('#subtab-bank-book-btn').click();
    await expect(page.locator('#subtab-bank-book')).toBeVisible();
    await expect(page.locator('#bankBookTable')).toBeVisible();

    // Switch to Voucher Summary subtab
    await page.locator('#subtab-voucher-summary-btn').click();
    await expect(page.locator('#subtab-voucher-summary')).toBeVisible();
    await expect(page.locator('#voucherSummaryTable')).toBeVisible();

    // Switch to Fee Reconciliation subtab
    await page.locator('#subtab-fee-recon-btn').click();
    await expect(page.locator('#subtab-fee-recon')).toBeVisible();
    await expect(page.locator('#feeReconTable')).toBeVisible();

    // Switch to Receivable Aging subtab
    await page.locator('#subtab-aging-btn').click();
    await expect(page.locator('#subtab-aging')).toBeVisible();
    await expect(page.locator('#receivableAgingTable')).toBeVisible();
    await expect(page.locator('#subtab-aging .progress')).toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('47.02: Responsive layout verification at mobile viewport', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 667 });

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const ledgerTabBtn = page.locator('#tab-ledger-btn');
    await expect(ledgerTabBtn).toBeVisible();
    await ledgerTabBtn.click();
    await expect(page.locator('#tab-ledger')).toBeVisible();

    // Verify subtabs wrap without horizontal window overflow
    const bodyWidth = await page.evaluate(() => document.body.scrollWidth);
    const windowWidth = await page.evaluate(() => window.innerWidth);
    expect(bodyWidth).toBeLessThanOrEqual(windowWidth + 5);
  });

  test('47.03: Export Ledger dropdown actions open document preview without invalid preview source error', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const ledgerTabBtn = page.locator('#tab-ledger-btn');
    await ledgerTabBtn.click();
    await expect(page.locator('#tab-ledger')).toBeVisible();

    // Open Export Ledger dropdown
    const exportDropdownBtn = page.locator('#tab-ledger .dropdown-toggle:has-text("Export Ledger")');
    await exportDropdownBtn.click();

    const tbPdfOption = page.locator('button[data-ledger-export="trial_balance"][data-doc-type="pdf"]');
    await expect(tbPdfOption).toBeVisible();

    // Trigger PDF preview popup
    const [previewPage] = await Promise.all([
      page.context().waitForEvent('page'),
      tbPdfOption.click()
    ]);

    await previewPage.waitForLoadState('domcontentloaded');
    await expect(previewPage.locator('body')).not.toContainText('Invalid preview source requested');
    await expect(previewPage.locator('.preview-title')).toContainText('Trial Balance Report');
    await expect(previewPage.locator('.doc-pill-pdf')).toBeVisible();

    const path = require('path');
    await previewPage.screenshot({ path: path.resolve(__dirname, '../../../playwright-screenshots/trial_balance_preview_fixed.png'), fullPage: false });
    await previewPage.close();

    errorMonitor.assertNoErrors();
  });

  test('47.04: Accounting Daybook owns financial reports and its export controls work', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('daybook?tab=reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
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

    errorMonitor.assertNoErrors();
  });
});
