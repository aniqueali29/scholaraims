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

  test('22.00: the page shell remains usable while report data loads separately', async ({ page }) => {
    await page.route('**/student_management/fee_reports.php?*student_position_content=1*', async route => {
      await new Promise(resolve => setTimeout(resolve, 700));
      await route.continue();
    });
    const query = new URLSearchParams({
      position_date_basis: 'issue',
      position_start_date: fixture.reportDate,
      position_end_date: fixture.reportDate,
      position_status: 'all',
      position_search: prefix,
    });
    await page.goto(`fee-reports/student-fee-position?${query}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#studentFeePositionLazyRoot')).toBeVisible();
    await expect(page.locator('#studentPositionExportButton')).toBeDisabled();
    await expect(page.locator('#studentReceivablesMasterExportButton')).toBeDisabled();
    await expect(page.locator('#studentFeePositionReport')).toHaveCount(0);
    await expect(page.locator('#studentFeePositionReport')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#studentPositionExportButton')).toBeEnabled();
    await expect(page.locator('#studentReceivablesMasterExportButton')).toBeEnabled();
    await expect(page.locator('#studentCollectionsReconciliationExportButton')).toBeEnabled();
    await expect(page.locator('#studentOutstandingAgingExportButton')).toBeEnabled();
  });

  test('22.01: one student row reconciles all controlled invoices and receipts', async ({ page }) => {
    await page.addInitScript(() => { window.feeReportsDelegatedEventsBound = true; });
    await openReport(page);
    const filteredSummary = page.locator('.student-position-filter-summary');
    await expect(filteredSummary).toBeVisible();
    await expect(filteredSummary.locator('.student-position-filter-summary-item')).toHaveCount(6);
    await expect(filteredSummary).toContainText('Total Fee');
    await expect(filteredSummary).toContainText('Discount');
    await expect(filteredSummary).toContainText('Fee After Discount');
    await expect(filteredSummary).toContainText('Amount Paid');
    await expect(filteredSummary).toContainText('Balance Left');
    await expect(filteredSummary).toContainText('Rs. 14,500,000');
    await expect(filteredSummary).toContainText('Rs. 1,000,000');
    await expect(filteredSummary).toContainText('Rs. 13,500,000');
    await expect(filteredSummary).toContainText('Rs. 5,500,000');
    await expect(filteredSummary).toContainText('Rs. 8,000,000');
    await expect(page.locator('.student-position-table tfoot')).toHaveCount(0);
    const summaryLayout = await filteredSummary.evaluate((summary) => {
      const items = [...summary.querySelectorAll('.student-position-filter-summary-item')];
      const numberTops = items.map(item => Math.round(item.querySelector('strong').getBoundingClientRect().top));
      return {
        numberTops,
        firstSeparator: getComputedStyle(items[0]).borderRightWidth,
      };
    });
    expect(new Set(summaryLayout.numberTops).size).toBe(1);
    expect(summaryLayout.firstSeparator).toBe('1px');
    const row = page.locator('.student-position-summary-row');
    await expect(row).toHaveCount(1);
    await expect(row).toContainText(prefix);
    await expect(row.locator('[data-label="Total Fee"]')).toContainText('14,500,000.00');
    await expect(row.locator('[data-label="Discount"]')).toContainText('1,000,000.00');
    await expect(row.locator('[data-label="Fee After Discount"]')).toContainText('13,500,000.00');
    await expect(row.locator('[data-label="Amount Paid"]')).toContainText('5,500,000.00');
    await expect(row.locator('[data-label="Balance Left"]')).toContainText('8,000,000.00');
    await expect(row.locator('[data-label="Records"]')).toContainText('56 invoice(s)');
    await expect(row.locator('[data-label="Records"]')).toContainText('55 collection(s)');
    await expect(row.locator('[data-label="Position"]')).toContainText('outstanding');
    await row.locator('.student-statement-toggle').click();
    const statement = page.locator('.student-annual-statement');
    await expect(statement).toBeVisible();
    const linkedBounds = await page.locator('.student-position-table').evaluate((table) => {
      const summary = table.querySelector('.student-position-summary-row');
      const statement = table.querySelector('.student-annual-statement');
      const summaryBox = summary.getBoundingClientRect();
      const statementBox = statement.getBoundingClientRect();
      return {
        left: Math.abs(summaryBox.left - statementBox.left),
        right: Math.abs(summaryBox.right - statementBox.right),
        gap: Math.abs(summaryBox.bottom - statementBox.top),
      };
    });
    expect(linkedBounds.left).toBeLessThanOrEqual(1);
    expect(linkedBounds.right).toBeLessThanOrEqual(1);
    expect(linkedBounds.gap).toBeLessThanOrEqual(1);
    await expect(statement).toContainText('Annual fee statement');
    await expect(statement.locator('.student-statement-totals')).toContainText('Expected By Today');
    await expect(statement.locator('.student-statement-totals')).toContainText('Late Payment');
    await expect(statement.locator('.student-statement-totals')).toContainText('Not Yet Due');
    await expect(statement.locator('.student-statement-totals')).toContainText('Balance Left');
    await expect(statement).toContainText('Charges raised');
    await expect(statement).toContainText('Payments received');
    await expect(statement.locator('.statement-invoice-table .installment-dates').first()).toContainText('Received');
    await expect(statement.locator('.statement-payment-table a[href*="print-fee-payment-receipt?"][aria-label^="Print "]')).toHaveCount(55);
    const recordOverflows = await statement.locator('.statement-scroll').evaluateAll((elements) => elements.map((element) => element.scrollWidth - element.clientWidth));
    expect(recordOverflows).toEqual([0, 0]);
    const scheduleToggle = statement.getByRole('button', { name: /Annual installment schedule/i });
    await expect(scheduleToggle).toHaveAttribute('aria-expanded', 'false');
    await expect(statement.locator('.installment-register-table')).not.toBeVisible();
    await scheduleToggle.click();
    await expect(scheduleToggle).toHaveAttribute('aria-expanded', 'true');
    await expect(statement.locator('.installment-register-table')).toBeVisible();
    await expect(statement.locator('.installment-register-table tbody tr')).not.toHaveCount(0);
    await expect(statement.locator('.installment-dates').first()).toContainText('Issued');
    await expect(statement.locator('.installment-dates').first()).toContainText('Due');
    await expect(statement.locator('.installment-dates').first()).toContainText('Received');
    await expect(statement.locator('.installment-register-table .statement-status').first()).toContainText(/paid|partial|due|upcoming/i);
    const installmentOverflow = await statement.locator('.installment-register-wrap').evaluate((element) => element.scrollWidth - element.clientWidth);
    expect(installmentOverflow).toBeLessThanOrEqual(1);
    const reportOverflow = await page.locator('.student-position-report .fee-report-table-responsive').evaluate((element) => element.scrollWidth - element.clientWidth);
    expect(reportOverflow).toBeLessThanOrEqual(1);

    await row.locator('[data-finance-case-open]').click();
    const caseModal = page.locator('#financeFollowUpModal');
    await expect(caseModal).toBeVisible();
    await caseModal.locator('#financeCaseIssueType').selectOption('payment_not_received');
    await caseModal.locator('#financeCaseStatus').selectOption('contacted');
    await caseModal.locator('#financeCaseFollowUpDate').fill('2026-10-30');
    await caseModal.locator('#financeCaseNote').fill(`${prefix} contacted guardian about outstanding balance`);
    await caseModal.getByRole('button', { name: 'Save follow-up' }).click();
    await expect(caseModal.locator('.finance-case-history-item').first()).toContainText(`${prefix} contacted guardian`);
    await caseModal.getByRole('button', { name: 'Cancel' }).click();
    await expect(row.locator('[data-finance-case-open]')).toContainText('Contacted');
    await row.locator('[data-finance-case-open]').click();
    await expect(caseModal.locator('#financeCaseStatus')).toHaveValue('contacted');
    await expect(caseModal.locator('#financeCaseNote')).toHaveValue(`${prefix} contacted guardian about outstanding balance`);
    await caseModal.getByRole('button', { name: 'Cancel' }).click();
  });

  test('22.02: position filters and Excel export preserve the selected scope', async ({ page }, testInfo) => {
    await openReport(page, 1280, fixture.reportDate, fixture.reportDate, 'outstanding');
    await expect(page.locator('#positionStatus')).toHaveValue('outstanding');
    await expect(page.locator('#studentFeePositionSearch')).toHaveValue(prefix);
    await page.getByRole('button', { name: 'Reports' }).click();
    await page.getByRole('button', { name: 'Consolidated Student Fee Position' }).click();
    const exportModal = page.locator('#studentPositionExportModal');
    await expect(exportModal).toBeVisible();
    await expect(exportModal.locator('input[name="position_start_date"]')).toHaveValue(fixture.reportDate);
    await expect(exportModal.locator('input[name="position_end_date"]')).toHaveValue(fixture.reportDate);
    await expect(exportModal.locator('input[name="position_status"]')).toHaveValue('outstanding');
    await expect(exportModal.locator('input[name="export_columns[]"]:checked')).toHaveCount(15);
    await exportModal.locator('.fee-position-export-column-customizer > summary').click();
    await exportModal.getByRole('button', { name: 'Select all' }).click();
    await expect(exportModal.locator('input[name="export_columns[]"]:checked')).toHaveCount(22);
    await exportModal.getByRole('button', { name: 'Clear' }).click();
    await expect(exportModal.locator('input[name="export_columns[]"]:checked')).toHaveCount(0);
    await exportModal.locator('input[name="export_columns[]"][data-default="1"]').evaluateAll((inputs) => {
      inputs.forEach((input) => {
        input.checked = true;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      exportModal.getByRole('button', { name: 'Download Excel' }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/^student-fee-position-\d{8}-\d{6}\.xlsx$/);
    await download.saveAs(testInfo.outputPath('student-fee-position.xlsx'));

    await page.getByRole('button', { name: 'Reports' }).click();
    await page.getByRole('button', { name: 'Student Receivables Master Register' }).click();
    const masterModal = page.locator('#studentReceivablesMasterExportModal');
    await expect(masterModal).toBeVisible();
    await expect(masterModal.locator('input[name="position_status"]')).toHaveValue('outstanding');
    await expect(masterModal.locator('input[name="master_columns[]"]:checked')).toHaveCount(28);
    await masterModal.locator('.fee-position-export-column-customizer > summary').click();
    await masterModal.getByRole('button', { name: 'Select all' }).click();
    await expect(masterModal.locator('input[name="master_columns[]"]:checked')).toHaveCount(32);
    const [masterDownload] = await Promise.all([
      page.waitForEvent('download'),
      masterModal.getByRole('button', { name: 'Download Excel' }).click(),
    ]);
    expect(masterDownload.suggestedFilename()).toMatch(/^student-receivables-master-\d{8}-\d{6}\.xlsx$/);
    await masterDownload.saveAs(testInfo.outputPath('student-receivables-master.xlsx'));

    await page.getByRole('button', { name: 'Reports' }).click();
    await page.getByRole('button', { name: 'Collections & Bank Reconciliation' }).click();
    await expect(page.locator('#studentCollectionsReconciliationExportModal')).toBeVisible();
    await expect(page.locator('#studentCollectionsReconciliationExportForm input[name="action"]')).toHaveValue('export_collections_reconciliation_xlsx');
    await page.locator('#studentCollectionsReconciliationExportModal').getByRole('button', { name: 'Cancel' }).click();

    await page.getByRole('button', { name: 'Reports' }).click();
    await page.getByRole('button', { name: 'Outstanding Receivables & Aging' }).click();
    await expect(page.locator('#studentOutstandingAgingExportModal')).toBeVisible();
    await expect(page.locator('#studentOutstandingAgingExportForm input[name="action"]')).toHaveValue('export_outstanding_aging_xlsx');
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
