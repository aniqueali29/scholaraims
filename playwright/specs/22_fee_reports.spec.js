// @ts-check
const { test, expect } = require('@playwright/test');
const { execFileSync } = require('child_process');
const path = require('path');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');

const credentials = getTestCredentials();
const prefix = `E2E_TEST_RPT_${Date.now().toString(36).toUpperCase()}_`;
const fixtureScript = path.resolve(__dirname, '../setup_fee_report_fixtures.php');
const phpBinary = process.env.PHP_BINARY || 'C:\\xampp\\php\\php.exe';
let fixture;

function runFixture(action) {
  return JSON.parse(execFileSync(phpBinary, [fixtureScript, action, credentials.accountant.email, prefix], { encoding: 'utf8' }).trim());
}

function currencyValue(text) {
  return (text.match(/[0-9][0-9,]*\.[0-9]{2}/)?.[0] || '').replace(/,/g, '');
}

async function openReport(page, width = 1280, start = fixture.reportDate, end = fixture.reportDate) {
  await page.setViewportSize({ width, height: 900 });
  const query = new URLSearchParams({ module: 'fee_reports.php', filter: 'custom', start_date: start, end_date: end });
  await page.goto(`student_management/index.php?${query}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });
}

function isReportRequest(request, filter) {
  return request.method() === 'GET'
    && request.url().includes('fee_reports.php')
    && new URL(request.url()).searchParams.get('filter') === filter;
}

test.describe('Phase 3.2 — Fee Reports', () => {
  test.use({ hasTouch: true });

  test.beforeAll(() => {
    if (!credentials.accountant?.email || !credentials.accountant?.password) return;
    fixture = runFixture('setup');
  });

  test.afterAll(() => {
    if (fixture) runFixture('cleanup');
  });

  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
  });

  test('22.01: KPI cards use the shared border treatment and reconcile controlled totals', async ({ page }) => {
    await openReport(page);
    const cards = page.locator('.fee-report-kpi-card');
    await expect(cards).toHaveCount(5);
    for (const card of await cards.all()) {
      const style = await card.evaluate(element => {
        const computed = getComputedStyle(element);
        return {
          top: computed.borderTopWidth,
          right: computed.borderRightWidth,
          bottom: computed.borderBottomWidth,
          left: computed.borderLeftWidth,
          before: getComputedStyle(element, '::before').content,
          after: getComputedStyle(element, '::after').content,
        };
      });
      expect(new Set([style.top, style.right, style.bottom, style.left]).size).toBe(1);
      expect([style.before, style.after].every(content => content === 'none' || content === 'normal')).toBe(true);
    }
    const values = await page.locator('.fee-report-stat-value').allTextContents();
    expect(currencyValue(values[0])).toBe('14500000.00'); // Total Billed
    expect(currencyValue(values[1])).toBe('5500000.00');  // Total Collected
    expect(currencyValue(values[2])).toBe('1000000.00');  // Discounts Granted
    expect(Number(currencyValue(values[3]))).toBeGreaterThanOrEqual(8000000.00);  // Outstanding Balance
    expect(values[4]).toContain('%');                     // Collection Rate
    expect(currencyValue(await page.locator('.report-footer-val').innerText())).toBe('5500000.00');
  });

  test('22.02: presets, custom Generate, and PDF/CSV exports preserve filters', async ({ page }) => {
    await openReport(page, 390);
    for (const [label, filter] of [['This Week', 'this_week'], ['This Month', 'this_month'], ['This Year', 'this_year']]) {
      const response = page.waitForResponse(result => isReportRequest(result.request(), filter));
      await page.locator(`[data-fee-reports-filter="${filter}"]`).tap();
      await expect(page.getByRole('button', { name: label, exact: true })).toHaveClass(/active/);
      await response;
    }

    await page.locator('[data-fee-reports-filter="custom"]').tap();
    await expect(page.locator('#customDateRange')).toBeVisible();
    await page.locator('#startDate').fill(fixture.reportDate);
    await page.locator('#endDate').fill(fixture.reportDate);
    const generateResponse = page.waitForResponse(result => isReportRequest(result.request(), 'custom'));
    await page.locator('.fee-report-gen-btn').tap();
    await generateResponse;
    await expect(page.locator('#filterType')).toHaveValue('custom');

    for (const format of ['pdf', 'csv']) {
      await page.locator('.sa-btn-export').click();
      const requestPromise = page.context().waitForEvent('request', { predicate: request => request.url().includes('/preview') && request.method() === 'POST' });
      await page.locator(`[data-fee-reports-action="export-${format}"]`).click();
      const body = (await requestPromise).postData() || '';
      expect(body).toContain(`doc_type=${format}`);
      expect(body).toContain('filter=custom');
      expect(body).toContain(`start_date=${fixture.reportDate}`);
      expect(body).toContain(`end_date=${fixture.reportDate}`);
    }
  });

  test('22.03: large detailed results use intentional mobile table scrolling', async ({ page }) => {
    await openReport(page, 320);
    await expect(page.locator('.report-row')).toHaveCount(fixture.payments);
    const layout = await page.evaluate(() => {
      const wrapper = document.querySelector('.fee-report-table-responsive');
      const table = document.querySelector('.fee-report-table');
      return {
        pageOverflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        overflowX: getComputedStyle(wrapper).overflowX,
        wrapperWidth: wrapper.clientWidth,
        tableWidth: table.scrollWidth,
        tableDisplay: getComputedStyle(table).display,
        rowDisplay: getComputedStyle(document.querySelector('.report-row')).display,
      };
    });
    expect(layout.pageOverflow).toBeLessThanOrEqual(1);
    expect(layout.overflowX).toBe('auto');
    expect(layout.tableWidth).toBeGreaterThan(layout.wrapperWidth);
    expect(layout.tableDisplay).toBe('table');
    expect(layout.rowDisplay).toBe('table-row');
    await expect(page.locator('.report-student-name').first()).toHaveAttribute('title', new RegExp(prefix));
    await expect(page.locator('.report-amount-value').first()).toContainText('100,000.00');
    await expect(page.locator('.report-receipt-badge').first()).toHaveAttribute('href', /print-fee-payment-receipt\?payment_id=\d+/);
    await expect(page.locator('.report-cell-invoice .badge').first()).toContainText(/fee|invoice|package/i);
  });

  test('22.04: an empty custom range remains usable and reports zero totals', async ({ page }) => {
    await openReport(page, 320, fixture.emptyDate, fixture.emptyDate);
    await expect(page.locator('.report-row')).toHaveCount(0);
    await expect(page.locator('.report-empty-row')).toContainText('No payment records found');
    const values = await page.locator('.fee-report-stat-value').allTextContents();
    expect(currencyValue(values[0])).toBe('0.00'); // Total Billed
    expect(currencyValue(values[1])).toBe('0.00'); // Total Collected
    expect(currencyValue(values[2])).toBe('0.00'); // Discounts Granted
    expect(Number(currencyValue(values[3]))).toBeGreaterThanOrEqual(8000000.00); // Outstanding Balance persists across date filters
    expect(values[4]).toContain('0.0%'); // Collection Rate
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });
});
