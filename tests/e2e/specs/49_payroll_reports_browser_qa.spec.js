// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 6.2 — Payroll and Statutory Reports QA Suite', () => {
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

  test('49.01: Payroll & Statutory Reports tab renders KPI cards, disbursement breakdown, and cycles table', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Visit Payroll module directly
    await page.goto('payroll?tab=reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Ensure tab button exists and is active
    const reportsTabBtn = page.locator('button[data-payroll-tab="reports"]');
    await expect(reportsTabBtn).toBeVisible({ timeout: 15000 });
    await expect(reportsTabBtn).toHaveClass(/active/);

    // 2. Ensure tab pane is visible
    const reportsPane = page.locator('#tab-reports');
    await expect(reportsPane).toBeVisible();

    // 3. Verify Filter Toolbar elements
    await expect(reportsPane.locator('select[name="year"]')).toBeVisible();
    await expect(reportsPane.locator('select[name="run_id"]')).toBeVisible();
    await expect(reportsPane.locator('button[type="submit"]:has-text("Apply")')).toBeVisible();
    await expect(reportsPane.locator('a:has-text("Export CSV")')).toBeVisible();

    // 4. Verify 6 KPI Cards are present
    await expect(reportsPane.getByText('Gross Payroll', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('Net Disbursed', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('Total Deductions', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('EOBI Remittance', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('SESSI Remittance', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('Income Tax', { exact: true })).toBeVisible();

    // 5. Verify Disbursement Distribution Cards
    await expect(reportsPane.getByText('Bank Transfer', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('Cash Disbursement', { exact: true })).toBeVisible();
    await expect(reportsPane.getByText('Cheque Payment', { exact: true })).toBeVisible();

    // 6. Verify Cycles Table Headers
    await expect(reportsPane.getByRole('columnheader', { name: 'RUN PERIOD' })).toBeVisible();
    await expect(reportsPane.getByRole('columnheader', { name: 'GROSS' })).toBeVisible();
    await expect(reportsPane.getByRole('columnheader', { name: 'NET PAYABLE' })).toBeVisible();
    await expect(reportsPane.getByRole('columnheader', { name: 'EOBI' })).toBeVisible();
    await expect(reportsPane.getByRole('columnheader', { name: 'SESSI' })).toBeVisible();

    // 7. Check for horizontal page overflow
    const hasHorizontalOverflow = await page.evaluate(() => {
      return document.documentElement.scrollWidth > document.documentElement.clientWidth;
    });
    expect(hasHorizontalOverflow).toBe(false);

    // Capture verification screenshot
    await page.screenshot({ path: path.join(screenshotDir, 'payroll_statutory_reports.png'), fullPage: false });

    errorMonitor.assertNoErrors('49.01 Payroll & Statutory Reports Presentation');
  });

  test('49.02: Tab switching between Runs and Reports updates browser URL query state', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Click on Payroll & Statutory Reports pill
    const reportsTabBtn = page.locator('button[data-payroll-tab="reports"]');
    await reportsTabBtn.click();
    await page.waitForTimeout(300);

    // URL should reflect tab=reports
    expect(page.url()).toContain('tab=reports');
    await expect(page.locator('#tab-reports')).toBeVisible();

    // Click back to Monthly Compilation Runs
    const runsTabBtn = page.locator('button[data-payroll-tab="runs"]');
    await runsTabBtn.click();
    await page.waitForTimeout(300);

    // URL should reflect tab=runs
    expect(page.url()).toContain('tab=runs');
    await expect(page.locator('#tab-runs')).toBeVisible();

    errorMonitor.assertNoErrors('49.02 Tab Switching URL State');
  });
});
