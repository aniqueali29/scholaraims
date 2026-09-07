// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 4.3 — Bank Reconciliation Reporting Browser QA Suite', () => {
  test.beforeAll(() => {
    if (!fs.existsSync(screenshotDir)) {
      fs.mkdirSync(screenshotDir, { recursive: true });
    }
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');

    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected (${dialog.type()}): "${dialog.message()}". ScholarAIMS must use smartConfirm or showToast.`);
    });

    const auth = new AuthHelper(page);
    await auth.login(credentials.accountant.email, credentials.accountant.password);
  });

  test('45.01: Bank Reconciliation tab renders financial cards, status pills, and data table', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Verify 3 tabs are present
    await expect(page.locator('#tab-collections-btn')).toBeVisible();
    await expect(page.locator('#tab-defaulters-btn')).toBeVisible();
    const reconTabBtn = page.locator('#tab-reconciliation-btn');
    await expect(reconTabBtn).toBeVisible();
    await expect(reconTabBtn).toContainText('Bank Reconciliation');

    // Click Bank Reconciliation tab
    await reconTabBtn.click();
    await expect(reconTabBtn).toHaveClass(/active/);
    const reconPane = page.locator('#tab-reconciliation');
    await expect(reconPane).toBeVisible();

    // Verify Tab Title
    await expect(reconPane.locator('h5')).toContainText('Bank Reconciliation & Scroll Analytics');

    // Verify 3 Financial Summary Cards
    const summaryBoxes = reconPane.locator('.fee-recon-stat-box');
    await expect(summaryBoxes).toHaveCount(3);
    await expect(summaryBoxes.nth(0)).toContainText('Total Bank Scroll Amount');
    await expect(summaryBoxes.nth(1)).toContainText('Total Realized / Posted Amount');
    await expect(summaryBoxes.nth(2)).toContainText('Difference / Unreconciled');

    // Verify Row Breakdown Badges
    await expect(reconPane).toContainText('Matched (Ready):');
    await expect(reconPane).toContainText('Posted:');
    await expect(reconPane).toContainText('Partial:');
    await expect(reconPane).toContainText('Duplicate:');
    await expect(reconPane).toContainText('Unmatched:');

    // Verify Bank Scroll Table
    const table = page.locator('#bankScrollTable');
    await expect(table).toBeVisible();
    const headers = await table.locator('thead th').allTextContents();
    const cleanHeaders = headers.map(h => h.trim().toUpperCase());
    expect(cleanHeaders).toContain('BATCH / REF');
    expect(cleanHeaders).toContain('STATEMENT DATE');
    expect(cleanHeaders).toContain('CHALLAN / CONSUMER #');
    expect(cleanHeaders).toContain('STUDENT / INVOICE');
    expect(cleanHeaders).toContain('BANK AMOUNT (PKR)');
    expect(cleanHeaders).toContain('POSTED AMOUNT (PKR)');
    expect(cleanHeaders).toContain('MATCH STATUS');
    expect(cleanHeaders).toContain('POSTING STATUS');

    await page.screenshot({ path: path.join(screenshotDir, '07_bank_reconciliation_desktop_tab.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('45.02: Tab switching between Collections, Defaulters, and Bank Reconciliation preserves state without reload', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Switch to Defaulters
    await page.locator('#tab-defaulters-btn').click();
    await expect(page.locator('#tab-defaulters')).toBeVisible();

    // Switch to Bank Reconciliation
    await page.locator('#tab-reconciliation-btn').click();
    await expect(page.locator('#tab-reconciliation')).toBeVisible();
    await expect(page.locator('#bankScrollTable')).toBeVisible();

    // Switch back to Fee Collections
    await page.locator('#tab-collections-btn').click();
    await expect(page.locator('#tab-collections')).toBeVisible();
    await expect(page.locator('#reportsTable')).toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('45.03: Bank Reconciliation mobile view (390px) renders cleanly without horizontal overflow', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Click Bank Reconciliation tab on mobile
    const reconTabBtn = page.locator('#tab-reconciliation-btn');
    await reconTabBtn.scrollIntoViewIfNeeded();
    await reconTabBtn.click();
    await expect(page.locator('#tab-reconciliation')).toBeVisible();

    // Check horizontal overflow
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // Verify 3 summary boxes stack
    const summaryBoxes = page.locator('.fee-recon-stat-box');
    await expect(summaryBoxes).toHaveCount(3);

    await page.locator('#tab-reconciliation').screenshot({ path: path.join(screenshotDir, '08_bank_reconciliation_mobile_390px.png') });
    errorMonitor.assertNoErrors();
  });
});
