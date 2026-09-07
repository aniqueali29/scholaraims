// @ts-check
const { test, expect } = require('@playwright/test');
const path = require('path');
const fs = require('fs');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();
const screenshotDir = path.resolve(__dirname, '../../../playwright-screenshots');

function parseCurrency(text) {
  const match = text.replace(/,/g, '').match(/[0-9]+\.?[0-9]*/);
  return match ? parseFloat(match[0]) : 0.0;
}

test.describe('Phase 4.3 — Fee Reports & Analytics Browser QA Suite', () => {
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

  test('44.01: Clean URL /fee-reports renders 5 KPI cards with correct labels, basis, and formatting', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await page.locator('#page-loader').waitFor({ state: 'detached', timeout: 6000 }).catch(() => {});
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Verify 5 KPI cards
    const kpiCards = page.locator('.fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(5);

    const labels = await page.locator('.fee-report-stat-label').allTextContents();
    expect(labels.map(l => l.trim())).toEqual([
      'Total Billed',
      'Total Collected',
      'Discounts Granted',
      'Outstanding Balance',
      'Collection Rate'
    ]);

    // Check specific KPI card badges / contexts
    await expect(page.locator('.fee-report-kpi-pending .fee-report-stat-basis')).toContainText('Active session open balance');
    await expect(page.locator('.fee-report-kpi-rate .fee-report-stat-context')).toContainText('Collected vs Net Billed');
    await expect(page.locator('.fee-report-kpi-rate .progress')).toBeVisible();

    await page.screenshot({ path: path.join(screenshotDir, '01_fee_reports_desktop_kpi_cards.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('44.02: Quick filter period buttons and custom date inputs operate cleanly', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Click 'This Week'
    const weekBtn = page.locator('[data-fee-reports-filter="this_week"]');
    await weekBtn.click();
    await expect(weekBtn).toHaveClass(/active/);
    await expect(page.locator('#filterType')).toHaveValue('this_week');

    // Click 'This Month'
    const monthBtn = page.locator('[data-fee-reports-filter="this_month"]');
    await monthBtn.click();
    await expect(monthBtn).toHaveClass(/active/);
    await expect(page.locator('#filterType')).toHaveValue('this_month');

    // Click 'This Year'
    const yearBtn = page.locator('[data-fee-reports-filter="this_year"]');
    await yearBtn.click();
    await expect(yearBtn).toHaveClass(/active/);
    await expect(page.locator('#filterType')).toHaveValue('this_year');

    // Click 'Custom Range'
    const customBtn = page.locator('[data-fee-reports-filter="custom"]');
    await customBtn.click();
    await expect(customBtn).toHaveClass(/active/);
    await expect(page.locator('#customDateRange')).toBeVisible();

    await page.screenshot({ path: path.join(screenshotDir, '02_fee_reports_period_filters.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('44.03: Tab navigation between Fee Collections and Outstanding & Defaulters preserves layout and data', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Initial state: Fee Collections tab active
    await expect(page.locator('#tab-collections-btn')).toHaveClass(/active/);
    await expect(page.locator('#tab-collections')).toBeVisible();
    await expect(page.locator('#reportsTable')).toBeVisible();

    // Click Outstanding & Defaulters tab
    const defaultersBtn = page.locator('#tab-defaulters-btn');
    await defaultersBtn.click();
    await expect(defaultersBtn).toHaveClass(/active/);
    await expect(page.locator('#tab-defaulters')).toBeVisible();
    await expect(page.locator('#defaultersTable')).toBeVisible();

    // Verify defaulters table structure
    const headers = await page.locator('#defaultersTable thead th').allTextContents();
    const cleanHeaders = headers.map(h => h.trim().toUpperCase());
    expect(cleanHeaders).toContain('STUDENT');
    expect(cleanHeaders).toContain('ROLL NO');
    expect(cleanHeaders).toContain('CLASS / PROGRAM');
    expect(cleanHeaders).toContain('CHALLAN / TITLE');
    expect(cleanHeaders).toContain('DUE DATE');
    expect(cleanHeaders).toContain('OVERDUE');
    expect(cleanHeaders).toContain('STATUS');

    // Verify challan cells are non-empty
    const challanCells = await page.locator('#defaultersTable tbody td[data-label="Challan / Title"]').all();
    for (const cell of challanCells) {
      const text = (await cell.innerText()).trim();
      expect(text.length).toBeGreaterThan(0);
      expect(text).not.toContain('Undefined');
    }

    await page.screenshot({ path: path.join(screenshotDir, '03_fee_reports_defaulters_tab.png'), fullPage: true });

    // Switch back to Collections tab
    await page.locator('#tab-collections-btn').click();
    await expect(page.locator('#tab-collections-btn')).toHaveClass(/active/);
    await expect(page.locator('#tab-collections')).toBeVisible();

    errorMonitor.assertNoErrors();
  });

  test('44.04: Payment Methods breakdown matches Total Collected and Invoice Titles breakdown shows Billing Basis', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Check Total Collected KPI value
    const collectedKpiText = await page.locator('.fee-report-kpi-collected .fee-report-stat-value').innerText();
    const collectedTotal = parseCurrency(collectedKpiText);

    // Payment Methods Card
    const methodsCard = page.locator('.fee-report-breakdown-card').first();
    await expect(methodsCard).toBeVisible();
    await expect(methodsCard.locator('.fee-report-breakdown-title')).toContainText('Payment Methods');

    const methodAmounts = await methodsCard.locator('.font-size-13.fw-bold.text-dark').allTextContents();
    if (methodAmounts.length > 0) {
      let sumMethods = 0.0;
      for (const amtText of methodAmounts) {
        sumMethods += parseCurrency(amtText);
      }
      expect(Math.abs(sumMethods - collectedTotal)).toBeLessThanOrEqual(0.05);
    }

    // Invoice Title Breakdown Card
    const titlesCard = page.locator('.fee-report-breakdown-card').nth(1);
    await expect(titlesCard).toBeVisible();
    await expect(titlesCard.locator('.fee-report-breakdown-title')).toContainText('Invoice Title Breakdown');
    await expect(titlesCard.getByText('Billing Basis')).toBeVisible();

    // Check table headers: if empty this month, switch to this_year or verify table
    let hasTable = await titlesCard.locator('table').isVisible().catch(() => false);
    if (!hasTable) {
      await page.locator('[data-fee-reports-filter="this_year"]').click();
      await page.waitForTimeout(500);
      hasTable = await titlesCard.locator('table').isVisible().catch(() => false);
    }

    if (hasTable) {
      const titlesHeaders = await titlesCard.locator('thead th').allTextContents();
      const cleanTitlesHeaders = titlesHeaders.map(h => h.trim());
      expect(cleanTitlesHeaders).toContain('Paid to Date');
      expect(cleanTitlesHeaders).toContain('Billed');
      expect(cleanTitlesHeaders).toContain('Outstanding');
    } else {
      await expect(titlesCard).toContainText('No invoice records found in this period');
    }

    await page.screenshot({ path: path.join(screenshotDir, '04_fee_reports_breakdowns.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('44.05: Export dropdown triggers preview with preserved filter parameters', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.goto('fee-reports?filter=this_month', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const exportBtn = page.locator('.sa-btn-export');
    await exportBtn.scrollIntoViewIfNeeded();
    await exportBtn.click();
    await expect(page.locator('.sa-export-menu')).toBeVisible();

    const pdfOption = page.locator('[data-fee-reports-action="export-pdf"]');
    const csvOption = page.locator('[data-fee-reports-action="export-csv"]');
    await expect(pdfOption).toBeVisible();
    await expect(csvOption).toBeVisible();

    // Verify PDF form submission
    const pdfRequestPromise = page.context().waitForEvent('request', {
      predicate: req => req.url().includes('/preview') && req.method() === 'POST'
    });
    await pdfOption.click();
    const pdfReq = await pdfRequestPromise;
    const postData = pdfReq.postData() || '';
    expect(postData).toContain('source=fee_reports');
    expect(postData).toContain('doc_type=pdf');
    expect(postData).toContain('filter=this_month');

    await page.screenshot({ path: path.join(screenshotDir, '05_fee_reports_export_menu.png'), fullPage: false });
    errorMonitor.assertNoErrors();
  });

  test('44.06: Mobile responsive layout (390px) operates without horizontal overflow or broken elements', async ({ page }) => {
    const errorMonitor = new ErrorMonitor(page);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Check for unwanted page horizontal scroll
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // KPI cards stacked
    const kpiCards = page.locator('.fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(5);

    // Tab buttons visible and responsive
    await expect(page.locator('#tab-collections-btn')).toBeVisible();
    await expect(page.locator('#tab-defaulters-btn')).toBeVisible();

    // Defaulters tab click on mobile
    await page.locator('#tab-defaulters-btn').click();
    await expect(page.locator('#tab-defaulters')).toBeVisible();

    const mobileOverflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(mobileOverflow).toBeLessThanOrEqual(1);

    await page.screenshot({ path: path.join(screenshotDir, '06_fee_reports_mobile_390px.png'), fullPage: true });
    errorMonitor.assertNoErrors();
  });
});
