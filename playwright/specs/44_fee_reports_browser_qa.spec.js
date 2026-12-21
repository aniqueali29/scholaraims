// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

const dedicatedReports = [
  ['student-fee-position', '#studentFeePositionReport'],
  ['technology-summary', '#technologyCollectionSummaryReport'],
  ['payments', '#reportsTable'],
  ['daily-cash', '#dailyCashTable'],
  ['challan-register', '#challanRegisterTable'],
  ['defaulters', '#defaultersTable'],
  ['installment-balances', '#installmentBalanceTable'],
  ['fee-heads', '#feeHeadsTable'],
  ['concessions', '#concessionRegisterTable'],
  ['student-ledger', '#tab-ledger'],
  ['admit-card-clearance', '#admitCardClearanceTable'],
];

test.describe('Fee Reports dedicated pages and sidebar navigation', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected: ${dialog.message()}`);
    });
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
  });

  test('44.01: the report landing page renders Student Fee Position without retired tabs', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });

    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'student-fee-position');
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveCount(1);
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveText('Student Fee Position');
    await expect(page.locator('.student-position-filter-summary')).toBeVisible();
    await expect(page.locator('.student-position-filter-summary-item')).toHaveCount(6);
    await expect(page.locator('#studentFeePositionReport')).toBeVisible();
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);
    errors.assertNoErrors();
  });

  test('44.02: Finance sidebar exposes all dedicated reports and tracks the active route', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const group = page.locator('.fee-reports-sidebar-group');
    const submenu = page.locator('#submenu-fee-reports');
    await group.locator(':scope > a.fee-reports-toggle').click();
    await expect(submenu).toHaveClass(/show|in/);
    await expect(submenu.locator('a.sidebar-link')).toHaveCount(11);

    const dailyCash = submenu.locator('[data-module="fee_reports.php?report=daily-cash"]');
    await dailyCash.click();
    await expect(page).toHaveURL(/fee-reports\/daily-cash/, { timeout: 10000 });
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 10000 });
    await expect(dailyCash).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  test('44.03: Student Fee Position filters and Excel export preserve the requested scope', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/student-fee-position?position_status=outstanding&position_date_basis=due&position_start_date=2026-10-01&position_end_date=2026-10-31', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#positionStatus')).toHaveValue('outstanding');
    await expect(page.locator('#positionDateBasis')).toHaveValue('due');
    await page.getByRole('button', { name: 'Reports' }).click();
    await page.getByRole('button', { name: 'Consolidated Student Fee Position' }).click();
    const exportModal = page.locator('#studentPositionExportModal');
    await expect(exportModal).toBeVisible();
    await expect(exportModal.locator('input[name="position_status"]')).toHaveValue('outstanding');
    await expect(exportModal.locator('input[name="position_date_basis"]')).toHaveValue('due');
    await expect(exportModal.locator('input[name="position_start_date"]')).toHaveValue('2026-10-01');
    await expect(exportModal.locator('input[name="position_end_date"]')).toHaveValue('2026-10-31');
    await expect(exportModal.locator('input[name="export_columns[]"]')).toHaveCount(22);
    errors.assertNoErrors();
  });

  for (const [slug, selector] of dedicatedReports) {
    test(`44.04 ${slug}: dedicated route renders only its report`, async ({ page }) => {
      const errors = new ErrorMonitor(page);
      await page.goto(`fee-reports/${slug}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', slug, { timeout: 15000 });
      await expect(page.locator('.sa-page-header .sa-page-title')).toHaveCount(1);
      await expect(page.locator(selector)).toBeVisible({ timeout: 15000 });
      await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
      await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);
      await expect(page.locator(`#submenu-fee-reports [data-module="fee_reports.php?report=${slug}"]`)).toHaveClass(/active/);
      errors.assertNoErrors();
    });
  }

  test('44.05: legacy tab and retired report URLs resolve to canonical pages', async ({ page }) => {
    await page.goto('fee-reports?tab=daily_cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'daily-cash', { timeout: 15000 });
    await expect(page.locator('#dailyCashTable')).toBeVisible();

    await page.goto('fee-reports?tab=installments', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'installment-balances', { timeout: 15000 });
    await expect(page.locator('#installmentBalanceTable')).toBeVisible();

    await page.goto('fee-reports/overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'student-fee-position', { timeout: 15000 });
    await expect(page.locator('#studentFeePositionReport')).toBeVisible();

    await page.goto('fee-reports/other-fees', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'fee-heads', { timeout: 15000 });
    await expect(page.locator('#otherFeeRegisterTable')).toBeVisible();

    await page.goto('fee-reports/reconciliation', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'student-ledger', { timeout: 15000 });
    await expect(page.locator('#feeReconTable')).toBeVisible();
  });

  test('44.06: Student Fee Position and Daily Cash remain contained on mobile', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    for (const path of ['fee-reports/student-fee-position', 'fee-reports/daily-cash']) {
      await page.goto(path, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(1);
    }
  });

  test('44.07: Daily Cash filters, CSV export, reload, and canonical route work', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#dailyCashFilterForm')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#dailyCashTable')).toBeVisible();

    await page.locator('#dailyFilterSubmitBtn').click();
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 15000 });

    const downloadPromise = page.waitForEvent('download');
    await page.locator('#exportDailyCashBtn').click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/^daily_cash_register_.*\.csv$/);

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    await expect(page.locator('[data-module="fee_reports.php?report=daily-cash"]')).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  const exportContracts = [
    ['challan-register', '#challanRegisterFilterForm', '#challanRegisterTable', '#exportChallanRegisterBtn', /export_challan_register_csv/],
    ['installment-balances', '#installmentBalanceFilterForm', '#installmentBalanceTable', '#exportInstallmentBalancesBtn', /export_student_installment_balances_csv/],
    ['fee-heads', '#otherFeeFilterForm', '#otherFeeRegisterTable', '#exportOtherFeeRegisterBtn', /export_other_fee_csv/],
    ['concessions', '#concessionFilterForm', '#concessionRegisterTable', '#exportConcessionRegisterBtn', /export_concession_csv/],
    ['admit-card-clearance', '#admitCardClearanceFilterForm', '#admitCardClearanceTable', '#exportAdmitCardClearanceBtn', /export_admit_card_clearance_csv/],
  ];

  for (const [slug, formSelector, tableSelector, exportSelector, exportPattern] of exportContracts) {
    test(`44.08 ${slug}: filter, export, reload, and mobile contracts`, async ({ page }) => {
      const errors = new ErrorMonitor(page);
      await page.goto(`fee-reports/${slug}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator(formSelector)).toBeVisible({ timeout: 15000 });
      await expect(page.locator(tableSelector)).toBeVisible();
      await expect(page.locator(exportSelector)).toHaveAttribute('href', exportPattern);
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', slug, { timeout: 15000 });
      await page.setViewportSize({ width: 390, height: 844 });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(1);
      errors.assertNoErrors();
    });
  }

  test('44.09: Daily Cash print opens a CSP-safe report', async ({ page, context }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    const popupPromise = context.waitForEvent('page');
    await page.locator('#printDailyCashBtn').click();
    const printPage = await popupPromise;
    await printPage.waitForLoadState('domcontentloaded');
    await expect(printPage).toHaveURL(/print-fee-report\?type=daily_cash/);
    await expect(printPage.locator('.report-title')).toHaveText('DAILY CASH COLLECTION REGISTER & CASHIER AUDIT');
    await expect(printPage.locator('.report-page-container')).toBeVisible();
    await printPage.close();
    errors.assertNoErrors();
  });

  test('44.10: reset and empty-state links stay SPA-routed', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/daily-cash?daily_date=2026-09-13', { waitUntil: 'domcontentloaded' });
    await page.locator('[data-fee-report-reset]').click();
    await expect(page).not.toHaveURL(/daily_date=2026-09-13/);
    await expect(page.locator('#dailyCashTable')).toBeVisible();

    await page.goto('fee-reports/daily-cash?daily_date=2026-09-13', { waitUntil: 'domcontentloaded' });
    const paymentAction = page.locator('.sa-table-empty-actions [data-module="fee_reports.php?report=payments"]');
    if (await paymentAction.count()) {
      await paymentAction.click();
      await expect(page).toHaveURL(/fee-reports\/payments/);
      await expect(page.locator('#reportsTable')).toBeVisible();
    }
    errors.assertNoErrors();
  });
});
