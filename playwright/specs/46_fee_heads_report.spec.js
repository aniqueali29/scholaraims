// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

test.describe('Fee Analysis dedicated report', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected: ${dialog.message()}`);
    });
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
    await page.goto('fee-reports/fee-heads', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'fee-heads', { timeout: 15000 });
  });

  test('46.01: route renders filters, reporting basis, KPIs, and fee-head table', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    const report = page.locator('#tab-fee-heads');
    await expect(report).toBeVisible();
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveText('Fee Analysis');
    await expect(page.locator('#feeHeadsFilterForm')).toBeVisible();
    await expect(page.locator('#feeHeadsFilterCategory')).toBeVisible();
    await expect(report.locator('.alert-info')).toContainText('Reporting Basis');
    await expect(report.locator('.alert-info')).toContainText('fee_invoices.title');
    await expect(report.locator('.fee-head-stat-box')).toHaveCount(8);
    await expect(report.locator('#feeHeadsTable')).toBeVisible();
    await expect(page.locator('#otherFeeFilterForm')).toBeVisible();
    await expect(page.locator('#otherFeeRegisterTable')).toBeVisible();
    await expect(page.locator('#exportOtherFeeRegisterBtn')).toHaveAttribute('href', /export_other_fee_csv/);
    await expect(page.locator('[data-module="fee_reports.php?report=fee-heads"]')).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  test('46.02: classification controls update the selected state', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    const all = page.locator('[data-fee-heads-filter="all"]');
    const tuition = page.locator('[data-fee-heads-filter="tuition_academic"]');
    const auxiliary = page.locator('[data-fee-heads-filter="other_auxiliary"]');
    const board = page.locator('[data-fee-heads-filter="sbte_board"]');

    await expect(page.locator('.fee-head-filter-btn')).toHaveCount(4);
    await tuition.click();
    await expect(tuition).toHaveClass(/active/);
    await expect(all).not.toHaveClass(/active/);
    await auxiliary.click();
    await expect(auxiliary).toHaveClass(/active/);
    await board.click();
    await expect(board).toHaveClass(/active/);
    await all.click();
    await expect(all).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  test('46.03: server filter submission preserves the dedicated route', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.locator('#feeHeadsFilterCategory').selectOption('tuition_academic');
    await page.locator('#feeHeadsFilterSubmitBtn').click();
    await expect(page).toHaveURL(/fee-reports\/fee-heads/);
    await expect(page.locator('#feeHeadsFilterCategory')).toHaveValue('tuition_academic');
    await expect(page.locator('#feeHeadsTable')).toBeVisible({ timeout: 15000 });
    errors.assertNoErrors();
  });

  test('46.04: mobile route has no global horizontal overflow', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#tab-fee-heads .fee-head-stat-box')).toHaveCount(8);
    await expect(page.locator('#feeHeadsTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
    errors.assertNoErrors();
  });
});
