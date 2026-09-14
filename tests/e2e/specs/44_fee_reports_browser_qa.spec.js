// @ts-check
const { test, expect } = require('@playwright/test');
const { AuthHelper, getTestCredentials } = require('../helpers/auth.helper');
const { ErrorMonitor } = require('../helpers/error-monitor');

const credentials = getTestCredentials();

test.describe('Fee Reports dedicated pages and sidebar navigation', () => {
  test.beforeEach(async ({ page }) => {
    test.skip(!credentials.accountant?.email || !credentials.accountant?.password, 'Accountant test credentials not configured');
    page.on('dialog', dialog => {
      dialog.dismiss();
      throw new Error(`Forbidden native browser dialog detected: ${dialog.message()}`);
    });
    await new AuthHelper(page).login(credentials.accountant.email, credentials.accountant.password);
  });

  test('44.01: Fee Reports opens Overview without an in-page report directory or tab bar', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });

    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'overview');
    await expect(page.locator('.fee-report-kpi-card')).toHaveCount(5);
    await expect(page.locator('#tab-rollup')).toBeVisible();
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);
    errors.assertNoErrors();
  });

  test('44.02: Fee Reports is a nested Finance sidebar group with dedicated report links', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    const group = page.locator('.fee-reports-sidebar-group');
    const toggle = group.locator(':scope > a.fee-reports-toggle');
    const submenu = page.locator('#submenu-fee-reports');
    await expect(toggle).toBeVisible();
    await toggle.click();
    await expect(submenu).toHaveClass(/show|in/);
    await expect(submenu.locator('a.sidebar-link')).toHaveCount(12);

    const dailyCash = submenu.locator('[data-module="fee_reports.php?report=daily-cash"]');
    await dailyCash.click();
    await expect(page).toHaveURL(/fee-reports\/daily-cash/, { timeout: 10000 });
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 10000 });
    await expect(submenu).toHaveClass(/show|in/);
    await expect(dailyCash).toHaveClass(/active/);
    errors.assertNoErrors();
  });

  test('44.03: Overview period filters preserve the selected report', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/overview', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    await page.locator('[data-fee-reports-filter="this_week"]').click();
    await expect(page).toHaveURL(/fee-reports\/overview/);
    await expect(page.locator('#filterType')).toHaveValue('this_week');
    await expect(page.locator('#module-content')).not.toHaveClass(/is-loading/);
    await expect(page.locator('#submenu-fee-reports')).toHaveClass(/show|in/);
    await expect(page.locator('[data-module="fee_reports.php?report=overview"]')).toHaveClass(/active/);

    await page.locator('[data-fee-reports-filter="custom"]').click();
    await expect(page.locator('#customDateRange')).toBeVisible();
    errors.assertNoErrors();
  });

  const dedicatedReports = [
    ['payments', '#reportsTable'],
    ['challan-register', '#challanRegisterTable'],
    ['defaulters', '#defaultersTable'],
    ['installment-balances', '#installmentBalanceTable'],
    ['fee-heads', '#feeHeadsTable'],
    ['other-fees', '#otherFeeRegisterTable'],
    ['concessions', '#concessionRegisterTable'],
    ['student-ledger', '#tab-ledger'],
    ['admit-card-clearance', '#admitCardClearanceTable'],
    ['reconciliation', '#tab-reconciliation'],
  ];

  for (const [slug, selector] of dedicatedReports) {
    test(`44.04 ${slug}: dedicated route renders its report only`, async ({ page }) => {
      const errors = new ErrorMonitor(page);
      await page.goto(`fee-reports/${slug}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', slug, { timeout: 15000 });
      await expect(page.locator(selector)).toBeVisible({ timeout: 15000 });
      await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
      errors.assertNoErrors();
    });
  }

  test('44.05: legacy tab URLs still resolve to dedicated report pages', async ({ page }) => {
    await page.goto('fee-reports?tab=daily_cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'daily-cash', { timeout: 15000 });
    await expect(page.locator('#dailyCashTable')).toBeVisible();

    await page.goto('fee-reports?tab=installments', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'installment-balances', { timeout: 15000 });
    await expect(page.locator('#installmentBalanceTable')).toBeVisible();
  });

  test('44.06: mobile Overview has no horizontal page overflow', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('fee-reports', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);
  });

  test('44.07: Daily Cash pilot standardized layout on desktop (1366x768)', async ({ page }, testInfo) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });

    // Page shell & active report
    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'daily-cash');

    // Exactly one page title rendered, no inner duplicate title
    const pageTitles = page.locator('.sa-page-header .sa-page-title');
    await expect(pageTitles).toHaveCount(1);
    await expect(pageTitles).toHaveText('Daily Cash Collection Register');
    await expect(page.locator('#tab-daily-cash h5:has-text("Daily Cash Collection Register")')).toHaveCount(0);

    // Header actions: Print and CSV export buttons
    await expect(page.locator('#printDailyCashBtn')).toBeVisible();
    await expect(page.locator('#exportDailyCashBtn')).toBeVisible();
    const dailyDownloadPromise = page.waitForEvent('download');
    await page.locator('#exportDailyCashBtn').click();
    const dailyDownload = await dailyDownloadPromise;
    expect(dailyDownload.suggestedFilename()).toMatch(/^daily_cash_register_.*\.csv$/);

    // No tab strip or directory
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);

    // Sidebar: submenu expanded and daily-cash link active
    const submenu = page.locator('#submenu-fee-reports');
    await expect(submenu).toHaveClass(/show|in/);
    const dailyCashLink = submenu.locator('[data-module="fee_reports.php?report=daily-cash"]');
    await expect(dailyCashLink).toHaveClass(/active/);

    // Report context strip
    const contextStrip = page.locator('.report-context-strip');
    await expect(contextStrip).toBeVisible();
    await expect(contextStrip).toContainText('Date Basis');
    await expect(contextStrip).toContainText('Payment Captured Date');

    // Filter panel
    await expect(page.locator('#dailyCashFilterForm')).toBeVisible();
    await expect(page.locator('#dailyFilterDate')).toBeVisible();
    await expect(page.locator('#dailyCashResetBtn')).toBeVisible();
    await expect(page.locator('#dailyFilterSubmitBtn')).toBeVisible();

    // KPI grid: 4 cards with expected headings
    const kpiCards = page.locator('#tab-daily-cash .fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(4);
    await expect(kpiCards.nth(0)).toContainText('Total Daily Collections');
    await expect(kpiCards.nth(1)).toContainText('Cash Register Total');
    await expect(kpiCards.nth(2)).toContainText('Bank & Digital Collections');
    await expect(kpiCards.nth(3)).toContainText('Unique Students Settled');

    // Table
    await expect(page.locator('#dailyCashTable')).toBeVisible();

    // Disclosure note
    await expect(page.locator('.report-disclosure-note')).toBeVisible();
    await expect(page.locator('.report-disclosure-note')).toContainText('fee_daily');

    errors.assertNoErrors();

    // Capture desktop screenshot
    await page.screenshot({ path: testInfo.outputPath('daily-cash-desktop.png'), fullPage: true });
  });

  test('44.08: Daily Cash filter submission preserves route and table', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // Submit filter form
    const submitBtn = page.locator('#dailyFilterSubmitBtn');
    await expect(submitBtn).toBeVisible();
    await submitBtn.click();

    // Wait and verify route preservation
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('.sa-page-header .sa-page-title')).toHaveText('Daily Cash Collection Register');

    errors.assertNoErrors();
  });

  test('44.09: mobile Daily Cash has no horizontal page overflow', async ({ page }, testInfo) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });
    await expect(page.locator('#dailyCashTable')).toBeVisible({ timeout: 15000 });

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    errors.assertNoErrors();

    // Capture mobile screenshot
    await page.screenshot({ path: testInfo.outputPath('daily-cash-mobile.png'), fullPage: true });
  });

  test('44.09b: Daily Cash preserves canonical /fee-reports/daily-cash URL on browser reload and keeps sidebar active', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);

    // Browser reload
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-reports-page-wrap')).toBeVisible({ timeout: 15000 });

    // URL MUST remain /fee-reports/daily-cash and NOT become /daily-cash
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    expect(page.url()).not.toMatch(/\/scholaraims\/daily-cash$/);

    // Direct visit to /daily-cash must canonically redirect to /fee-reports/daily-cash
    await page.goto('daily-cash', { waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/fee-reports\/daily-cash/, { timeout: 15000 });
    const submenu = page.locator('#submenu-fee-reports');
    await expect(submenu).toHaveClass(/show|in/);
    const dailyCashLink = submenu.locator('[data-module="fee_reports.php?report=daily-cash"]');
    await expect(dailyCashLink).toHaveClass(/active/);

    errors.assertNoErrors();
  });

  test('44.09c: Payment Register standardized layout on desktop (1366x768) and mobile (390x844)', async ({ page }, testInfo) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/payments', { waitUntil: 'domcontentloaded' });

    // Page shell & active report
    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'payments');

    // Exactly one page title rendered, no inner duplicate title
    const pageTitles = page.locator('.sa-page-header .sa-page-title');
    await expect(pageTitles).toHaveCount(1);
    await expect(pageTitles).toHaveText('Payment Register');
    await expect(page.locator('#tab-collections h5:has-text("Detailed Collection Records")')).toHaveCount(0);

    // Header actions: Export dropdown
    await expect(page.locator('.sa-btn-export')).toBeVisible();

    // No tab strip or directory
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);

    // Sidebar: submenu expanded and payments link active
    const submenu = page.locator('#submenu-fee-reports');
    await expect(submenu).toHaveClass(/show|in/);
    const paymentsLink = submenu.locator('[data-module="fee_reports.php?report=payments"]');
    await expect(paymentsLink).toHaveClass(/active/);

    // Report context strip
    const contextStrip = page.locator('.report-context-strip');
    await expect(contextStrip).toBeVisible();
    await expect(contextStrip).toContainText('Date Basis');
    await expect(contextStrip).toContainText('Payment Captured Date');

    // KPI grid: 4 cards with expected headings
    const kpiCards = page.locator('#tab-collections .fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(4);
    await expect(kpiCards.nth(0)).toContainText('Total Collections');
    await expect(kpiCards.nth(1)).toContainText('Collection Receipts');
    await expect(kpiCards.nth(2)).toContainText('Unique Students');
    await expect(kpiCards.nth(3)).toContainText('Average Receipt');

    // Primary table shell & reportsTable
    await expect(page.locator('#reportsTable')).toBeVisible();

    // Disclosure note
    await expect(page.locator('#tab-collections .report-disclosure-note')).toBeVisible();
    await expect(page.locator('#tab-collections .report-disclosure-note')).toContainText('fee_payments');

    // Desktop screenshot
    await page.screenshot({ path: testInfo.outputPath('payment-register-desktop.png'), fullPage: true });

    // Mobile containment
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#reportsTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // Mobile screenshot
    await page.screenshot({ path: testInfo.outputPath('payment-register-mobile.png'), fullPage: true });

    // Browser reload preserves canonical /fee-reports/payments
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/fee-reports\/payments/);
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'payments');

    errors.assertNoErrors();
  });

  test('44.09d: Challan Register standardized layout on desktop (1366x768) and mobile (390x844)', async ({ page, context }, testInfo) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/challan-register', { waitUntil: 'domcontentloaded' });

    // Page shell & active report
    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'challan-register');

    // Exactly one page title rendered, no inner duplicate title
    const pageTitles = page.locator('.sa-page-header .sa-page-title');
    await expect(pageTitles).toHaveCount(1);
    await expect(pageTitles).toHaveText('Challan Register');
    await expect(page.locator('#tab-challans h5:has-text("Challan Register")')).toHaveCount(0);

    // Header actions: Print Register and Export CSV buttons
    await expect(page.locator('#printChallanRegisterBtn')).toBeVisible();
    await expect(page.locator('#exportChallanRegisterBtn')).toBeVisible();

    // No tab strip or directory
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);

    // Sidebar: submenu expanded and challan-register link active
    const submenu = page.locator('#submenu-fee-reports');
    await expect(submenu).toHaveClass(/show|in/);
    const challanLink = submenu.locator('[data-module="fee_reports.php?report=challan-register"]');
    await expect(challanLink).toHaveClass(/active/);

    // Report context strip
    const contextStrip = page.locator('.report-context-strip');
    await expect(contextStrip).toBeVisible();
    await expect(contextStrip).toContainText('Date Basis');
    await expect(contextStrip).toContainText('Challan Issue Date');

    // Filter panel
    await expect(page.locator('#challanRegisterFilterForm')).toBeVisible();
    await expect(page.locator('#challanStartDate')).toBeVisible();
    await expect(page.locator('#challanEndDate')).toBeVisible();
    await expect(page.locator('#challanTechnology')).toBeVisible();
    await expect(page.locator('#challanAcademicYear')).toBeVisible();
    await expect(page.locator('#challanShift')).toBeVisible();
    await expect(page.locator('#challanStatus')).toBeVisible();
    await expect(page.locator('#challanSearch')).toBeVisible();
    await expect(page.locator('#challanRegisterResetBtn')).toBeVisible();

    // KPI grid: 4 cards with expected headings
    const kpiCards = page.locator('#tab-challans .fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(4);
    await expect(kpiCards.nth(0)).toContainText('Issued Challans');
    await expect(kpiCards.nth(1)).toContainText('Net Issued Value');
    await expect(kpiCards.nth(2)).toContainText('Paid Collections');
    await expect(kpiCards.nth(3)).toContainText('Outstanding Balance');

    // Primary table shell & challanRegisterTable
    await expect(page.locator('#challanRegisterTable')).toBeVisible();

    // Disclosure note
    await expect(page.locator('#tab-challans .report-disclosure-note')).toBeVisible();
    await expect(page.locator('#tab-challans .report-disclosure-note')).toContainText('voucher.scx');

    // Submit an operational filter and verify it survives canonical navigation.
    await page.locator('#challanStatus').selectOption('unpaid');
    await Promise.all([
      page.waitForURL(/fee-reports\/challan-register.*challan_status=unpaid/),
      page.locator('#challanRegisterFilterForm button[type="submit"]').click(),
    ]);
    await expect(page.locator('#challanStatus')).toHaveValue('unpaid');
    await expect(page.locator('#challanRegisterTable')).toBeVisible();

    // Exercise filtered export and print actions.
    await expect(page.locator('#exportChallanRegisterBtn')).toHaveAttribute('href', /challan_status=unpaid/);
    const downloadPromise = page.waitForEvent('download');
    await page.locator('#exportChallanRegisterBtn').click();
    const download = await downloadPromise;
    expect(download.suggestedFilename()).toMatch(/^challan_register_.*\.csv$/);

    const popupPromise = context.waitForEvent('page');
    await page.locator('#printChallanRegisterBtn').click();
    const printPage = await popupPromise;
    await printPage.waitForLoadState('domcontentloaded');
    await expect(printPage).toHaveURL(/print-fee-report\?type=challans.*challan_status=unpaid/);
    await expect(printPage.locator('.report-title')).toHaveText('CHALLAN REGISTER & RECEIVABLES REPORT');
    await printPage.close();

    // Desktop screenshot
    await page.screenshot({ path: testInfo.outputPath('challan-register-desktop.png'), fullPage: true });

    // Mobile containment
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#challanRegisterTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // Mobile screenshot
    await page.screenshot({ path: testInfo.outputPath('challan-register-mobile.png'), fullPage: true });

    // Browser reload preserves canonical /fee-reports/challan-register
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/fee-reports\/challan-register/);
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'challan-register');

    errors.assertNoErrors();
  });

  test('44.09e: Defaulters Report standardized layout on desktop (1366x768) and mobile (390x844)', async ({ page }, testInfo) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/defaulters', { waitUntil: 'domcontentloaded' });

    // Page shell & active report
    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'defaulters');

    // Exactly one page title rendered, no inner duplicate title
    const pageTitles = page.locator('.sa-page-header .sa-page-title');
    await expect(pageTitles).toHaveCount(1);
    await expect(pageTitles).toHaveText('Defaulters & Overdue Invoices');
    await expect(page.locator('#tab-defaulters h5:has-text("Outstanding Balances & Defaulters")')).toHaveCount(0);

    // Header actions: Export dropdown
    await expect(page.locator('.sa-btn-export')).toBeVisible();

    // No tab strip or directory
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);

    // Sidebar: submenu expanded and defaulters link active
    const submenu = page.locator('#submenu-fee-reports');
    await expect(submenu).toHaveClass(/show|in/);
    const defaultersLink = submenu.locator('[data-module="fee_reports.php?report=defaulters"]');
    await expect(defaultersLink).toHaveClass(/active/);

    // Report context strip
    const contextStrip = page.locator('.report-context-strip');
    await expect(contextStrip).toBeVisible();
    await expect(contextStrip).toContainText('Date Basis');
    await expect(contextStrip).toContainText('Current Outstanding Session Balance as of today');

    // KPI grid: 4 cards with expected headings
    const kpiCards = page.locator('#tab-defaulters .fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(4);
    await expect(kpiCards.nth(0)).toContainText('Outstanding Balance');
    await expect(kpiCards.nth(1)).toContainText('Defaulter Invoices');
    await expect(kpiCards.nth(2)).toContainText('Unique Students');
    await expect(kpiCards.nth(3)).toContainText('Overdue Invoices');

    // Primary table shell & defaultersTable
    await expect(page.locator('#defaultersTable')).toBeVisible();

    // Disclosure note
    await expect(page.locator('#tab-defaulters .report-disclosure-note')).toBeVisible();
    await expect(page.locator('#tab-defaulters .report-disclosure-note')).toContainText('fee_invoices');

    // Desktop screenshot
    await page.screenshot({ path: testInfo.outputPath('defaulters-desktop.png'), fullPage: true });

    // Mobile containment
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#defaultersTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // Mobile screenshot
    await page.screenshot({ path: testInfo.outputPath('defaulters-mobile.png'), fullPage: true });

    // Browser reload preserves canonical /fee-reports/defaulters
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/fee-reports\/defaulters/);
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'defaulters');

    errors.assertNoErrors();
  });

  test('44.09f: Student Installment Balances standardized layout on desktop (1366x768) and mobile (390x844)', async ({ page }, testInfo) => {
    const errors = new ErrorMonitor(page);
    await page.setViewportSize({ width: 1366, height: 768 });
    await page.goto('fee-reports/installment-balances', { waitUntil: 'domcontentloaded' });

    // Page shell & active report
    const reportPage = page.locator('.fee-reports-page-wrap');
    await expect(reportPage).toBeVisible({ timeout: 15000 });
    await expect(reportPage).toHaveAttribute('data-active-report', 'installment-balances');

    // Exactly one page title rendered, no inner duplicate title
    const pageTitles = page.locator('.sa-page-header .sa-page-title');
    await expect(pageTitles).toHaveCount(1);
    await expect(pageTitles).toHaveText('Installment Balances');
    await expect(page.locator('#tab-installments h5:has-text("Student Installment Balance Report")')).toHaveCount(0);

    // Header actions: Export CSV button
    await expect(page.locator('#exportInstallmentBalancesBtn')).toBeVisible();
    await expect(page.locator('#exportInstallmentBalancesBtn')).toHaveAttribute('href', /export_student_installment_balances_csv/);

    // No tab strip or directory
    await expect(page.locator('.fee-reports-tabs-wrap')).toHaveCount(0);
    await expect(page.locator('#reportDirectoryGrid')).toHaveCount(0);

    // Sidebar: submenu expanded and installment-balances link active
    const submenu = page.locator('#submenu-fee-reports');
    await expect(submenu).toHaveClass(/show|in/);
    const installmentLink = submenu.locator('[data-module="fee_reports.php?report=installment-balances"]');
    await expect(installmentLink).toHaveClass(/active/);

    // Report context strip
    const contextStrip = page.locator('.report-context-strip');
    await expect(contextStrip).toBeVisible();
    await expect(contextStrip).toContainText('Date Basis');
    await expect(contextStrip).toContainText('14-Installment Matrix');

    // Filter panel
    await expect(page.locator('#installmentBalanceFilterForm')).toBeVisible();
    await expect(page.locator('#installmentAcademicYear')).toBeVisible();
    await expect(page.locator('#installmentNumber')).toBeVisible();
    await expect(page.locator('#installmentBalanceStatus')).toBeVisible();
    await expect(page.locator('#installmentTechnology')).toBeVisible();
    await expect(page.locator('#installmentShift')).toBeVisible();
    await expect(page.locator('#installmentSearch')).toBeVisible();
    await expect(page.locator('#installmentBalanceResetBtn')).toBeVisible();

    // KPI grid: 4 cards with expected headings
    const kpiCards = page.locator('#tab-installments .fee-report-kpi-card');
    await expect(kpiCards).toHaveCount(4);
    await expect(kpiCards.nth(0)).toContainText('Students');
    await expect(kpiCards.nth(1)).toContainText('Installments');
    await expect(kpiCards.nth(2)).toContainText('Paid Amount');
    await expect(kpiCards.nth(3)).toContainText('Outstanding Balance');

    // Primary table shell & installmentBalanceTable
    await expect(page.locator('#installmentBalanceTable')).toBeVisible();

    // FoxPro historical snapshot section
    await expect(page.locator('#foxproInstallmentSnapshot')).toBeVisible();
    await expect(page.locator('#foxproYearBalanceTable')).toBeVisible();
    await expect(page.locator('#foxproInstallmentAuditTable')).toBeVisible();

    // Disclosure note
    await expect(page.locator('#tab-installments .report-disclosure-note')).toBeVisible();
    await expect(page.locator('#tab-installments .report-disclosure-note')).toContainText('Split title fallback');

    // Desktop screenshot
    await page.screenshot({ path: testInfo.outputPath('installment-balances-desktop.png'), fullPage: true });

    // Mobile containment
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.locator('#installmentBalanceTable')).toBeVisible();
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(1);

    // Mobile screenshot
    await page.screenshot({ path: testInfo.outputPath('installment-balances-mobile.png'), fullPage: true });

    // Browser reload preserves canonical /fee-reports/installment-balances
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page).toHaveURL(/fee-reports\/installment-balances/);
    await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', 'installment-balances');

    errors.assertNoErrors();
  });

  test('44.10: Overview breakdowns and export preview preserve the reporting period', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/overview?filter=this_month', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.fee-report-breakdown-card').first()).toContainText('Payment Methods');
    await expect(page.locator('.fee-report-breakdown-card').nth(1)).toContainText('Invoice Title Breakdown');
    await expect(page.locator('.fee-report-breakdown-card').nth(1)).toContainText('Billing Basis');

    await page.locator('.sa-btn-export').click();
    const pdfOption = page.locator('[data-fee-reports-action="export-pdf"]');
    await expect(pdfOption).toBeVisible();
    const requestPromise = page.context().waitForEvent('request', {
      predicate: request => request.url().includes('/preview') && request.method() === 'POST'
    });
    await pdfOption.click();
    const request = await requestPromise;
    expect(request.postData() || '').toContain('source=fee_reports');
    expect(request.postData() || '').toContain('doc_type=pdf');
    expect(request.postData() || '').toContain('filter=this_month');
    errors.assertNoErrors();
  });

  const reportContracts = [
    ['challan-register', '#challanRegisterFilterForm', '#challanRegisterTable', '#exportChallanRegisterBtn', /export_challan_register_csv/],
    ['installment-balances', '#installmentBalanceFilterForm', '#installmentBalanceTable', '#exportInstallmentBalancesBtn', /export_student_installment_balances_csv/],
    ['other-fees', '#otherFeeFilterForm', '#otherFeeRegisterTable', '#exportOtherFeeRegisterBtn', /export_other_fee_csv/],
    ['concessions', '#concessionFilterForm', '#concessionRegisterTable', '#exportConcessionRegisterBtn', /export_concession_csv/],
    ['admit-card-clearance', '#admitCardClearanceFilterForm', '#admitCardClearanceTable', '#exportAdmitCardClearanceBtn', /export_admit_card_clearance_csv/],
  ];

  for (const [slug, formSelector, tableSelector, exportSelector, exportPattern] of reportContracts) {
    test(`44.11 ${slug}: filters, export, refresh, and mobile containment remain functional`, async ({ page }) => {
      const errors = new ErrorMonitor(page);
      await page.goto(`fee-reports/${slug}`, { waitUntil: 'domcontentloaded' });
      await expect(page.locator(formSelector)).toBeVisible({ timeout: 15000 });
      await expect(page.locator(tableSelector)).toBeVisible();
      await expect(page.locator(exportSelector)).toHaveAttribute('href', exportPattern);
      await expect(page).toHaveURL(new RegExp(`fee-reports/${slug}`));
      await page.reload({ waitUntil: 'domcontentloaded' });
      await expect(page.locator('.fee-reports-page-wrap')).toHaveAttribute('data-active-report', slug, { timeout: 15000 });
      await expect(page.locator(tableSelector)).toBeVisible();
      await page.setViewportSize({ width: 390, height: 844 });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(1);
      errors.assertNoErrors();
    });
  }

  test('44.12: Daily Cash print action opens a CSP-safe A4 report', async ({ page, context }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/daily-cash', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#printDailyCashBtn')).toBeVisible({ timeout: 15000 });
    const popupPromise = context.waitForEvent('page');
    await page.locator('#printDailyCashBtn').click();
    const printPage = await popupPromise;
    const printErrors = new ErrorMonitor(printPage);
    await printPage.waitForLoadState('domcontentloaded');
    await expect(printPage).toHaveURL(/print-fee-report\?type=daily_cash/);
    await expect(printPage.locator('.report-title')).toHaveText('DAILY CASH COLLECTION REGISTER & CASHIER AUDIT');
    await expect(printPage.locator('.report-page-container')).toBeVisible();
    await printPage.evaluate(() => {
      window.__printCalled = false;
      window.print = () => { window.__printCalled = true; };
    });
    await printPage.locator('#printReportButton').click();
    expect(await printPage.evaluate(() => window.__printCalled)).toBe(true);
    await printPage.emulateMedia({ media: 'print' });
    await expect(printPage.locator('.screen-toolbar')).toBeHidden();
    printErrors.assertNoErrors();
    errors.assertNoErrors();
  });

  test('44.13: standardized reset and empty-state actions remain SPA-routed', async ({ page }) => {
    const errors = new ErrorMonitor(page);
    await page.goto('fee-reports/daily-cash?daily_date=2026-09-13', { waitUntil: 'domcontentloaded' });
    const reset = page.locator('[data-fee-report-reset]');
    await expect(reset).toBeVisible({ timeout: 15000 });
    await reset.click();
    await expect(page).toHaveURL(/fee-reports\/daily-cash/);
    await expect(page.locator('#dailyCashTable')).toBeVisible();

    const paymentAction = page.locator('.sa-table-empty-actions [data-module="fee_reports.php?report=payments"]');
    if (await paymentAction.count()) {
      await paymentAction.click();
      await expect(page).toHaveURL(/fee-reports\/payments/);
      await expect(page.locator('#reportsTable')).toBeVisible();
    }
    errors.assertNoErrors();
  });
});
