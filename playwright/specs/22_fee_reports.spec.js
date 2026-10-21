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

async function openReport(page, width = 1280, start = fixture.reportDate, end = fixture.reportDate, status = 'all') {
  await page.setViewportSize({ width, height: 900 });
  const query = new URLSearchParams({
    position_date_basis: 'issue',
    position_start_date: start,
    position_end_date: end,
    position_status: status,
    position_search: prefix,
  });
  await page.goto(`fee-reports/student-fee-position?${query}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('#studentFeePositionReport')).toBeVisible({ timeout: 15000 });
}

test.describe('Student Fee Position report', () => {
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

  test('22.01: one student row reconciles all controlled invoices and receipts', async ({ page }) => {
    await openReport(page);
    await expect(page.locator('.fee-report-kpi-card')).toHaveCount(6);
    const row = page.locator('.student-position-summary-row');
    await expect(row).toHaveCount(1);
    await expect(row).toContainText(prefix);
    await expect(row.locator('[data-label="Annual Fee"]')).toContainText('14,500,000.00');
    await expect(row.locator('[data-label="Concession"]')).toContainText('1,000,000.00');
    await expect(row.locator('[data-label="Net Fee"]')).toContainText('13,500,000.00');
    await expect(row.locator('[data-label="Received"]')).toContainText('5,500,000.00');
    await expect(row.locator('[data-label="Closing Balance"]')).toContainText('8,000,000.00');
    await expect(row.locator('[data-label="Records"]')).toContainText('56 invoice(s)');
    await expect(row.locator('[data-label="Records"]')).toContainText('55 receipt(s)');
    await expect(row.locator('[data-label="Position"]')).toContainText('outstanding');
    await row.locator('.student-statement-toggle').click();
    const statement = page.locator('.student-annual-statement');
    await expect(statement).toBeVisible();
    await expect(statement).toContainText('Complete annual fee statement');
    await expect(statement.getByRole('link', { name: 'Receipt' })).toHaveCount(55);
  });

  test('22.02: position filters and CSV export preserve the selected scope', async ({ page }) => {
    await openReport(page, 1280, fixture.reportDate, fixture.reportDate, 'outstanding');
    await expect(page.locator('#positionStatus')).toHaveValue('outstanding');
    await expect(page.locator('#studentFeePositionSearch')).toHaveValue(prefix);
    const exportLink = page.getByRole('link', { name: 'Export CSV' });
    await expect(exportLink).toHaveAttribute('href', /action=export_student_fee_position_csv/);
    const href = await exportLink.getAttribute('href');
    expect(href).toContain(`position_start_date=${fixture.reportDate}`);
    expect(href).toContain(`position_end_date=${fixture.reportDate}`);
    expect(href).toContain('position_status=outstanding');
  });

  test('22.03: mobile results become readable cards without page overflow', async ({ page }) => {
    await openReport(page, 320);
    await expect(page.locator('.student-position-summary-row')).toHaveCount(1);
    await expect(page.locator('.student-position-table td[data-label]')).not.toHaveCount(0);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('22.04: an empty date range stays usable and reports no matches', async ({ page }) => {
    await openReport(page, 320, fixture.emptyDate, fixture.emptyDate);
    await expect(page.locator('.student-position-table tbody')).toContainText('No student fee positions match these filters.');
    await expect(page.locator('.student-position-table tbody tr')).toHaveCount(1);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });
});
