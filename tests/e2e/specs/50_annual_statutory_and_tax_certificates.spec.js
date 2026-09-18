// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

test.describe('Phase 6.4 — Annual Statutory Returns & Tax Certificates QA Suite', () => {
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

  test('50.01: Annual Statutory Returns & Tax Certificates tab renders KPI cards, 12-month matrix, and sub-views', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    // 1. Visit Payroll module directly on Annual tab
    await page.goto('payroll?tab=annual', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Ensure tab button exists and is active
    const annualTabBtn = page.locator('button[data-payroll-tab="annual"]');
    await expect(annualTabBtn).toBeVisible({ timeout: 15000 });
    await expect(annualTabBtn).toHaveClass(/active/);

    // 2. Ensure tab pane is visible
    const annualPane = page.locator('#tab-annual');
    await expect(annualPane).toBeVisible();

    // 3. Verify Filter Toolbar elements
    await expect(annualPane.locator('select[name="year"]')).toBeVisible();
    await expect(annualPane.locator('button[type="submit"]:has-text("Apply")')).toBeVisible();
    await expect(annualPane.locator('button:has-text("Export CSV")')).toBeVisible();
    await expect(annualPane.locator('button[data-payroll-action="print-annual"]')).toBeVisible();

    // 4. Verify Sub-navigation Pills
    await expect(annualPane.locator('#pills-combined-tab')).toBeVisible();
    await expect(annualPane.locator('#pills-eobi-tab')).toBeVisible();
    await expect(annualPane.locator('#pills-sessi-tab')).toBeVisible();
    await expect(annualPane.locator('#pills-tax-tab')).toBeVisible();
    await expect(annualPane.locator('#pills-cert-tab')).toBeVisible();

    // 5. Verify 5 KPI Cards are present
    await expect(annualPane.getByText('Finalized Gross', { exact: true })).toBeVisible();
    await expect(annualPane.getByText('Net Disbursed', { exact: true })).toBeVisible();
    await expect(annualPane.getByText('Annual EOBI Contribution', { exact: true })).toBeVisible();
    await expect(annualPane.getByText('Annual SESSI Contribution', { exact: true })).toBeVisible();
    await expect(annualPane.getByText('Income Tax (Sec 149)', { exact: true })).toBeVisible();

    // 6. Verify 12-Month Matrix Table Headers
    await expect(annualPane.getByRole('columnheader', { name: 'MONTH' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'CYCLES' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'STAFF' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'GROSS' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'NET DISBURSED' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'EOBI TOTAL' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'SESSI TOTAL' })).toBeVisible();
    await expect(annualPane.getByRole('columnheader', { name: 'INCOME TAX' })).toBeVisible();

    // 7. Check for horizontal page overflow
    const hasHorizontalOverflow = await page.evaluate(() => {
      return document.documentElement.scrollWidth > document.documentElement.clientWidth;
    });
    expect(hasHorizontalOverflow).toBe(false);

    // Capture verification screenshot
    await page.screenshot({ path: path.join(screenshotDir, 'annual_statutory_returns.png'), fullPage: false });

    errorMonitor.assertNoErrors('50.01 Annual Statutory Returns Presentation');
  });

  test('50.02: Sub-view navigation toggles EOBI return and Staff Tax Certificate views cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll?tab=annual', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    const annualPane = page.locator('#tab-annual');

    // 1. Switch to Annual EOBI Return sub-tab
    await annualPane.locator('#pills-eobi-tab').click();
    await page.waitForTimeout(200);
    await expect(annualPane.locator('#pills-eobi')).toBeVisible();
    await expect(annualPane.locator('a:has-text("Export EOBI Return CSV")')).toBeVisible();

    // 2. Switch to Annual SESSI Return sub-tab
    await annualPane.locator('#pills-sessi-tab').click();
    await page.waitForTimeout(200);
    await expect(annualPane.locator('#pills-sessi')).toBeVisible();
    await expect(annualPane.locator('a:has-text("Export SESSI Return CSV")')).toBeVisible();

    // 3. Switch to Income Tax Withholding sub-tab
    await annualPane.locator('#pills-tax-tab').click();
    await page.waitForTimeout(200);
    await expect(annualPane.locator('#pills-tax')).toBeVisible();
    await expect(annualPane.locator('a:has-text("Export Income Tax CSV")')).toBeVisible();

    // 4. Switch to Staff Tax Withholding Certificate sub-tab
    await annualPane.locator('#pills-cert-tab').click();
    await page.waitForTimeout(200);
    await expect(annualPane.locator('#pills-cert')).toBeVisible();

    // Staff selector must be visible
    await expect(annualPane.locator('#certificateStaffSelect')).toBeVisible();

    // If certificate records exist, check certificate card elements
    const certCard = annualPane.locator('.annual-tax-certificate');
    const hasCert = await certCard.isVisible().catch(() => false);
    if (hasCert) {
      await expect(certCard.getByText('Certificate of Collection / Deduction of Income Tax')).toBeVisible();
      await expect(certCard.getByText('Section 149 of the Income Tax Ordinance, 2001').first()).toBeVisible();
      await expect(certCard.getByText('Prepared By')).toBeVisible();
      await expect(certCard.getByText('Verified By')).toBeVisible();
      await expect(certCard.getByText('Authorized Signatory')).toBeVisible();
    }

    // Capture screenshot of certificate sub-view
    await page.screenshot({ path: path.join(screenshotDir, 'annual_tax_certificate_subview.png'), fullPage: false });

    errorMonitor.assertNoErrors('50.02 Annual Statutory Sub-Views');
  });

  test('50.03: Navigation tab switching between Reports and Annual syncs URL query state', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('payroll?tab=reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});

    // Click Annual Returns pill
    const annualTabBtn = page.locator('button[data-payroll-tab="annual"]');
    await annualTabBtn.click();
    await page.waitForTimeout(300);

    expect(page.url()).toContain('tab=annual');
    await expect(page.locator('#tab-annual')).toBeVisible();

    // Click back to Payroll & Statutory Reports pill
    const reportsTabBtn = page.locator('button[data-payroll-tab="reports"]');
    await reportsTabBtn.click();
    await page.waitForTimeout(300);

    expect(page.url()).toContain('tab=reports');
    await expect(page.locator('#tab-reports')).toBeVisible();

    errorMonitor.assertNoErrors('50.03 Tab Navigation Sync');
  });
});
